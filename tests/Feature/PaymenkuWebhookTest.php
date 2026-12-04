<?php

namespace Tests\Feature;

use App\Models\Lowongan;
use App\Models\TransaksiAd;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymenkuWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function transaksi(array $atribut = []): TransaksiAd
    {
        $lowongan = Lowongan::factory()->create();

        return TransaksiAd::create($atribut + ['perusahaan_id' => $lowongan->perusahaan_id, 'lowongan_id' => $lowongan->id,
            'reference_id' => 'ADS-UJI', 'paket' => '3 Hari', 'durasi_hari' => 3, 'amount_dasar' => 10000,
            'channel_code' => 'uji', 'status' => 'pending', 'is_sandbox' => false]);
    }

    private function kirim(array $data): TestResponse
    {
        config(['services.paymenku.webhook_secret' => 'secret-untuk-tes']);
        $timestamp = (string) now()->timestamp;

        return $this->postJson(route('webhook.paymenku'), $data, [
            'X-PaymenKu-Timestamp' => $timestamp,
            'X-PaymenKu-Signature' => hash_hmac('sha256', $timestamp.'.'.json_encode($data), 'secret-untuk-tes'),
        ]);
    }

    public static function pembayaranDiabaikan(): array
    {
        return [
            'tanpa id' => [[], [], 'missing_transaction_id'],
            'id tidak cocok' => [['trx_id' => 'TRX-1'], ['reference_id' => 'ADS-UJI', 'trx_id' => 'TRX-2'], 'transaction_id_mismatch'],
            'sandbox dari merchant' => [[], ['reference_id' => 'ADS-UJI', 'trx_id' => 'TRX-2', 'is_sandbox' => true], 'sandbox_disabled'],
            'sandbox tersimpan' => [['is_sandbox' => true], ['reference_id' => 'ADS-UJI'], 'sandbox_disabled'],
        ];
    }

    #[DataProvider('pembayaranDiabaikan')]
    public function test_webhook_diabaikan_tanpa_mengubah_transaksi(array $atribut, array $data, string $alasan): void
    {
        config(['services.paymenku.allow_sandbox' => false]);
        $transaksi = $this->transaksi($atribut);

        $this->kirim($data + ['status' => 'paid'])->assertOk()->assertJsonPath('ignored', $alasan);

        $this->assertDatabaseHas('transaksi_ads', ['id' => $transaksi->id, 'trx_id' => $atribut['trx_id'] ?? null, 'status' => 'pending']);
        $this->assertNull($transaksi->lowongan->iklan_sampai);
    }

    public function test_pembayaran_hanya_menambah_durasi_iklan_sekali_meski_webhook_tiba_tidak_berurutan(): void
    {
        $this->freezeSecond();
        $transaksi = $this->transaksi();
        $data = ['reference_id' => $transaksi->reference_id, 'trx_id' => 'TRX-1'];

        $this->kirim($data + ['status' => 'paid'])->assertOk();
        $this->kirim(['trx_id' => 'TRX-1', 'status' => 'expired'])->assertOk();
        $this->kirim(['trx_id' => 'TRX-1', 'status' => 'paid'])->assertOk();

        $this->assertDatabaseHas('transaksi_ads', ['id' => $transaksi->id, 'status' => 'paid', 'trx_id' => 'TRX-1']);
        $tanggalIklan = $transaksi->lowongan()->firstOrFail()->iklan_sampai;
        $this->assertTrue($tanggalIklan->equalTo(now()->addDays(3)));
        $this->kirim($data + ['status' => 'refunded'])->assertOk();
        $this->kirim($data + ['status' => 'paid'])->assertOk();
        $this->assertSame($tanggalIklan->toDateTimeString(), $transaksi->lowongan()->firstOrFail()->iklan_sampai->toDateTimeString());
        $this->assertSame('refunded', $transaksi->fresh()->status);
    }

    public function test_webhook_tanpa_tanda_tangan_ditolak(): void
    {
        $transaksi = $this->transaksi();

        $this->postJson(route('webhook.paymenku'), ['reference_id' => $transaksi->reference_id, 'status' => 'paid'])->assertUnauthorized();

        $this->assertSame('pending', $transaksi->fresh()->status);
    }
}
