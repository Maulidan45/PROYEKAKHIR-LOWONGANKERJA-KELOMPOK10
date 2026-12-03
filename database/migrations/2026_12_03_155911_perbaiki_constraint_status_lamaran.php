<?php

use App\Models\Lamaran;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel lamarans masih terikat CHECK constraint lama dari enum awal
     * ('Dikirim', 'Ditinjau', 'Diterima', 'Ditolak'), padahal aplikasi sudah
     * memakai 6 status baru. Setiap INSERT dengan status baru (mis. saat pelamar
     * mengirim lamaran) gagal dengan "Check violation" -> error 500.
     *
     * Ganti constraint agar sesuai Lamaran::STATUS.
     */
    public function up(): void
    {
        if (! Schema::hasTable('lamarans') || ! Schema::hasColumn('lamarans', 'status')) {
            return;
        }

        $daftarStatus = Lamaran::STATUS;

        if (DB::getDriverName() === 'pgsql') {
            // Normalkan data lama ke status baru agar lolos constraint baru.
            DB::table('lamarans')->where('status', 'Dikirim')->update(['status' => 'Lamaran Terkirim']);
            DB::table('lamarans')->where('status', 'Ditinjau')->update(['status' => 'Seleksi Administrasi']);

            DB::statement('ALTER TABLE lamarans DROP CONSTRAINT IF EXISTS lamarans_status_check');
            DB::statement('ALTER TABLE lamarans DROP CONSTRAINT IF EXISTS lamarans_status_check_older');

            $daftar = collect($daftarStatus)
                ->map(fn (string $status): string => "'".str_replace("'", "''", $status)."'")
                ->implode(', ');

            DB::statement("ALTER TABLE lamarans ADD CONSTRAINT lamarans_status_check CHECK (status IN ({$daftar}))");

            return;
        }

        // SQLite / MySQL: enum/check lama tidak menghalangi, cukup pastikan data normalkan.
        DB::table('lamarans')->where('status', 'Dikirim')->update(['status' => 'Lamaran Terkirim']);
        DB::table('lamarans')->where('status', 'Ditinjau')->update(['status' => 'Seleksi Administrasi']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('lamarans') || DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE lamarans DROP CONSTRAINT IF EXISTS lamarans_status_check');
        DB::statement("ALTER TABLE lamarans ADD CONSTRAINT lamarans_status_check CHECK (status IN ('Dikirim', 'Ditinjau', 'Diterima', 'Ditolak'))");
    }
};
