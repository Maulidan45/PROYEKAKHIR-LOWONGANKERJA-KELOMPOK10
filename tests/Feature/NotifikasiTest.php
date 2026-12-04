<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifikasiPerusahaanNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotifikasiTest extends TestCase
{
    use LazilyRefreshDatabase;

    public static function peran(): array
    {
        return [['user'], ['perusahaan'], ['admin']];
    }

    #[DataProvider('peran')]
    public function test_dashboard_menampilkan_pesan_satu_kali(string $role): void
    {
        $pengguna = User::factory()->create(['role' => $role]);
        $pesan = 'Perubahan <profil> tersimpan.';

        $halaman = $this->actingAs($pengguna)->withSession(['status' => $pesan])
            ->get(route('dashboard.role', $role))->assertOk()->assertSee($pesan);

        $this->assertSame(1, substr_count($halaman->getContent(), e($pesan)));
    }

    public function test_baca_semua_menyimpan_status_milik_sendiri_dan_memberi_konfirmasi_sekali(): void
    {
        [$pemilik, $lain] = User::factory()->count(2)->create(['role' => 'perusahaan']);
        foreach ([$pemilik, $lain] as $akun) {
            $akun->notify(new VerifikasiPerusahaanNotification($akun));
        }

        $this->actingAs($pemilik)->post(route('notifikasi.baca'), [], ['Referer' => route('notifikasi.index')])
            ->assertRedirectToRoute('notifikasi.index')->assertSessionHas('status');

        $this->assertSame(0, $pemilik->unreadNotifications()->count());
        $this->assertSame(1, $lain->unreadNotifications()->count());
        $this->get(route('notifikasi.index'))->assertOk()->assertSee('Semua notifikasi ditandai sudah dibaca.');
        $this->get(route('notifikasi.index'))->assertOk()->assertDontSee('Semua notifikasi ditandai sudah dibaca.');
    }

    public function test_tidak_dapat_membaca_notifikasi_akun_lain(): void
    {
        [$pemilik, $lain] = User::factory()->count(2)->create(['role' => 'perusahaan']);
        $pemilik->notify(new VerifikasiPerusahaanNotification($pemilik));

        $this->actingAs($lain)->post(route('notifikasi.baca_satu', $pemilik->notifications()->firstOrFail()->id))->assertNotFound();

        $this->assertSame(1, $pemilik->unreadNotifications()->count());
    }

    public function test_buka_notifikasi_hanya_mengarah_ke_aplikasi_sendiri(): void
    {
        $akun = User::factory()->create(['role' => 'perusahaan']);
        $akun->notify(new VerifikasiPerusahaanNotification($akun));
        $notifikasi = $akun->notifications()->firstOrFail();

        $this->actingAs($akun)->post(route('notifikasi.baca_satu', $notifikasi->id))->assertRedirectToRoute('akun.edit');
        $notifikasi->update(['data' => ['url' => 'https://example.org/']]);
        $this->post(route('notifikasi.baca_satu', $notifikasi->id))->assertRedirectToRoute('notifikasi.index');
    }
}
