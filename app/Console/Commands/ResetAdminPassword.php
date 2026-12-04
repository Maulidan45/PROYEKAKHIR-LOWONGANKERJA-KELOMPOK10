<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

#[Signature('app:reset-admin-password')]
#[Description('Reset kata sandi admin utama dengan aman')]
class ResetAdminPassword extends Command
{
    /**
     * Reset password admin utama melalui input rahasia di terminal server.
     */
    public function handle(): int
    {
        $admin = User::query()
            ->where('email', 'admin@lokerku.id')
            ->where('role', 'admin')
            ->first();

        if (! $admin) {
            $this->error('Akun admin utama tidak ditemukan atau tidak lagi memiliki peran admin.');

            return self::FAILURE;
        }

        if ($admin->is_banned) {
            $this->error('Akun admin utama sedang diblokir. Pulihkan akses akun sebelum mereset kata sandi.');

            return self::FAILURE;
        }

        $kataSandiBaru = $this->secret('Kata sandi admin baru (minimal 12 karakter)', false);

        if (! is_string($kataSandiBaru)
            || mb_strlen($kataSandiBaru) < 12
            || strlen($kataSandiBaru) > 72
            || str_contains($kataSandiBaru, "\0")) {
            $this->error('Kata sandi harus minimal 12 karakter, maksimal 72 byte, dan tanpa karakter null.');

            return self::FAILURE;
        }

        if (Hash::check($kataSandiBaru, $admin->password)) {
            $this->error('Kata sandi baru harus berbeda dari kata sandi saat ini.');

            return self::FAILURE;
        }

        $konfirmasi = $this->secret('Ulangi kata sandi admin baru', false);

        if (! is_string($konfirmasi) || ! hash_equals($kataSandiBaru, $konfirmasi)) {
            $this->error('Konfirmasi kata sandi tidak cocok. Kata sandi tidak diubah.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($admin, $kataSandiBaru): void {
            $admin->forceFill([
                'password' => $kataSandiBaru,
                'remember_token' => null,
            ])->save();

            $admin->tokens()->delete();
            DB::table('sessions')->where('user_id', $admin->id)->delete();
            DB::table('password_reset_tokens')->where('email', $admin->email)->delete();
        });

        $this->info('Kata sandi admin berhasil direset. Silakan masuk menggunakan kata sandi baru.');

        return self::SUCCESS;
    }
}
