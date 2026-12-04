<?php

namespace Tests\Feature\Console\Commands;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class ResetAdminPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_log_in_with_the_new_password_after_a_secure_reset(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@lokerku.id',
            'role' => 'admin',
            'password' => 'kata-sandi-lama-yang-kuat',
        ]);
        $admin->createToken('sesi-lama');
        DB::table('sessions')->insert([
            'id' => 'sesi-admin-lama',
            'user_id' => $admin->id,
            'payload' => '',
            'last_activity' => time(),
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => $admin->email,
            'token' => 'token-lama',
            'created_at' => now(),
        ]);

        $kataSandiBaru = 'KataSandiAdminBaru!2026';
        $this->artisan('app:reset-admin-password')
            ->expectsQuestion('Kata sandi admin baru (minimal 12 karakter)', $kataSandiBaru)
            ->expectsQuestion('Ulangi kata sandi admin baru', $kataSandiBaru)
            ->expectsOutputToContain('Kata sandi admin berhasil direset.')
            ->doesntExpectOutputToContain($kataSandiBaru)
            ->assertSuccessful();

        $admin->refresh();
        $this->assertSame('admin', $admin->role);
        $this->assertTrue(Hash::check($kataSandiBaru, $admin->password));
        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $admin->id)->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-admin-lama']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $admin->email]);

        $this->withoutVite()
            ->post(route('login.store'), ['email' => $admin->email, 'password' => 'admin12345678'])
            ->assertRedirectToRoute('login')
            ->assertSessionHasErrors('email');

        $this->withoutVite()
            ->post(route('login.store'), ['email' => $admin->email, 'password' => $kataSandiBaru])
            ->assertRedirectToRoute('dashboard')
            ->assertSessionHasNoErrors();
    }

    public function test_mismatched_confirmation_does_not_change_the_admin_password_or_sessions(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@lokerku.id',
            'role' => 'admin',
            'password' => 'kata-sandi-lama-yang-kuat',
        ]);
        $admin->createToken('sesi-lama');

        $this->artisan('app:reset-admin-password')
            ->expectsQuestion('Kata sandi admin baru (minimal 12 karakter)', 'KataSandiBaruAman!2026')
            ->expectsQuestion('Ulangi kata sandi admin baru', 'KonfirmasiYangBerbeda!2026')
            ->expectsOutputToContain('Konfirmasi kata sandi tidak cocok.')
            ->assertFailed();

        $this->assertTrue(Hash::check('kata-sandi-lama-yang-kuat', $admin->fresh()->password));
        $this->assertSame(1, PersonalAccessToken::query()->where('tokenable_id', $admin->id)->count());
    }

    public function test_short_password_does_not_change_the_admin_password(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@lokerku.id',
            'role' => 'admin',
            'password' => 'kata-sandi-lama-yang-kuat',
        ]);

        $this->artisan('app:reset-admin-password')
            ->expectsQuestion('Kata sandi admin baru (minimal 12 karakter)', 'pendek')
            ->expectsOutputToContain('minimal 12 karakter')
            ->assertFailed();

        $this->assertTrue(Hash::check('kata-sandi-lama-yang-kuat', $admin->fresh()->password));
    }
}
