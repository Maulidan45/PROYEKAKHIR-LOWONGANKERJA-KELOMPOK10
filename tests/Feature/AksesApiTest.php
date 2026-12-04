<?php

namespace Tests\Feature;

use App\Models\Laporan;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AksesApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_akun_diblokir_tidak_mendapat_token_baru(): void
    {
        $akun = User::factory()->create(['is_banned' => true]);

        $this->postJson(route('api.v1.auth.login'), ['email' => $akun->email, 'password' => 'password', 'device_name' => 'uji'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_token_yang_terbit_sebelum_pemblokiran_ditolak(): void
    {
        $akun = User::factory()->create();
        $token = $akun->createToken('uji')->plainTextToken;
        $akun->forceFill(['is_banned' => true])->save();

        $this->withToken($token)->getJson(route('api.v1.auth.me'))->assertForbidden();
    }

    public function test_akun_aktif_bisa_masuk_dan_mengakses_profil(): void
    {
        $akun = User::factory()->create();

        $token = $this->postJson(route('api.v1.auth.login'), ['email' => $akun->email, 'password' => 'password', 'device_name' => 'uji'])
            ->assertSuccessful()->json('token');

        $this->withToken($token)->getJson(route('api.v1.auth.me'))->assertOk()->assertJsonPath('data.id', $akun->id);
    }

    public function test_admin_bisa_memblokir_akun_dari_laporan_tanpa_catatan_opsional(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $terlapor = User::factory()->create();
        $laporan = Laporan::create(['pelapor_id' => User::factory()->create()->id, 'terlapor_user_id' => $terlapor->id,
            'jenis' => 'pengguna', 'kategori_laporan' => 'Lainnya', 'deskripsi' => 'Laporan uji', 'status' => 'baru']);

        $this->actingAs($admin)->patch(route('admin.laporan.update', $laporan), ['status' => 'selesai', 'tindakan' => 'ban_pengguna'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $terlapor->id, 'is_banned' => true, 'alasan_ban' => 'Laporan: Lainnya']);
    }

    public function test_data_jumlah_yang_melampaui_batas_input_langsung_ditolak_dengan_aman(): void
    {
        $akun = User::factory()->create(['email' => 'admin@example.test']);

        $response = $this->postJson(route('api.v1.auth.login'), ['email' => $akun->email, 'password' => '1e100000000', 'device_name' => 'uji']);

        $response->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertStringNotContainsString('max_input_vars', strtolower($response->getContent()));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
