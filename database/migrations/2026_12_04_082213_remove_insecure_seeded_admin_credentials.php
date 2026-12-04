<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $emailAkunContoh = [
            'admin@lokerku.id',
            'test@example.com',
            'hr@nusantaradigital.id',
            'rekrutmen@samudralogistik.id',
            'karir@karyamandiri.co.id',
            'talent@cakrawalakreatif.id',
            'hrd@sentosamanufaktur.co.id',
            'karir@harmonihospitality.id',
        ];

        $akunContoh = DB::table('users')->whereIn('email', $emailAkunContoh);

        foreach ($akunContoh->pluck('id') as $id) {
            $pengguna = DB::table('users')->where('id', $id)->first();
            if (! $pengguna) {
                continue;
            }

            $kredensialAwal = match ($pengguna->email) {
                'admin@lokerku.id' => 'admin12345678',
                'test@example.com' => 'password',
                default => 'password123',
            };

            if (! Hash::check($kredensialAwal, $pengguna->password)) {
                continue;
            }

            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $id)->delete();
            DB::table('sessions')->where('user_id', $id)->delete();
            DB::table('password_reset_tokens')->where('email', $pengguna->email)->delete();
            DB::table('users')->where('id', $id)->update([
                'password' => Hash::make(Str::password(64)),
                'remember_token' => null,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Restore removed accounts only after their owners reset credentials securely.
    }
};
