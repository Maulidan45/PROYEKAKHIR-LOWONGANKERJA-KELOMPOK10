<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class KredensialAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_migrasi_hanya_mereset_sandi_contoh_dan_mencabut_token_dan_sesinya(): void
    {
        $this->withoutVite();

        $admin = User::factory()->create(['email' => 'admin@lokerku.id', 'role' => 'admin', 'password' => Hash::make('admin12345678')]);
        $contoh = User::factory()->create(['email' => 'hr@nusantaradigital.id', 'role' => 'perusahaan', 'password' => Hash::make('password123')]);
        $asli = User::factory()->create(['email' => 'test@example.com', 'password' => 'kata-sandi-asli-yang-kuat']);
        $admin->createToken('contoh');
        $contoh->createToken('contoh');
        $asli->createToken('asli');
        DB::table('sessions')->insert([['id' => 'contoh-admin', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'contoh-perusahaan', 'user_id' => $contoh->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'akun-asli', 'user_id' => $asli->id, 'payload' => '', 'last_activity' => time()]]);

        $migrasi = require database_path('migrations/2026_12_04_082213_remove_insecure_seeded_admin_credentials.php');
        $migrasi->up();

        $this->assertFalse(Hash::check('admin12345678', $admin->fresh()->password));
        $this->assertFalse(Hash::check('password123', $contoh->fresh()->password));
        $this->assertSame('admin', $admin->fresh()->role);
        $this->assertTrue(Hash::check('kata-sandi-asli-yang-kuat', $asli->fresh()->password));
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $contoh->id)->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $admin->id)->count());
        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $asli->id)->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $contoh->id)->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $admin->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $asli->id)->count());
    }

    public function test_promosi_admin_tidak_menghapus_satu_satunya_admin_aktif(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $akun = User::factory()->create();

        $this->artisan('app:promote-admin', ['email' => $akun->email])->assertFailed();

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin']);
        $this->assertDatabaseHas('users', ['id' => $akun->id, 'role' => 'user']);
    }
}
