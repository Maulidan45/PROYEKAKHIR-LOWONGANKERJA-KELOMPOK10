<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hapus semua lowongan hasil sinkronisasi API eksternal (Remotive) beserta akun
     * perusahaan otomatisnya, lalu buang kolom pelacak sumber eksternal.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('lowongans', 'sumber')) {
            return;
        }

        $idLowonganEksternal = DB::table('lowongans')
            ->where('sumber', '!=', 'internal')
            ->orWhereNotNull('eksternal_id')
            ->pluck('id');

        $idPerusahaanEksternal = DB::table('lowongans')
            ->whereIn('id', $idLowonganEksternal)
            ->whereNotNull('perusahaan_id')
            ->pluck('perusahaan_id')
            ->unique()
            ->values();

        DB::table('simpan_lowongans')->whereIn('lowongan_id', $idLowonganEksternal)->delete();
        DB::table('transaksi_ads')->whereIn('lowongan_id', $idLowonganEksternal)->delete();
        DB::table('lamarans')->whereIn('lowongan_id', $idLowonganEksternal)->delete();
        DB::table('lowongans')->whereIn('id', $idLowonganEksternal)->delete();

        $idPerusahaanMasihDipakai = DB::table('lowongans')
            ->whereIn('perusahaan_id', $idPerusahaanEksternal)
            ->pluck('perusahaan_id');

        DB::table('users')
            ->whereIn('id', $idPerusahaanEksternal)
            ->whereNotIn('id', $idPerusahaanMasihDipakai)
            ->where('email', 'like', '%@eksternal.lokerku.local')
            ->delete();

        Schema::table('lowongans', function (Blueprint $tabel): void {
            $tabel->dropUnique(['eksternal_id']);
            $tabel->dropColumn(['sumber', 'eksternal_id', 'sumber_url']);
        });
    }

    /**
     * Pulihkan kolom pelacak sumber eksternal (data lowongan yang sudah dihapus tidak dikembalikan).
     */
    public function down(): void
    {
        Schema::table('lowongans', function (Blueprint $tabel): void {
            $tabel->string('sumber', 30)->default('internal')->after('aktif');
            $tabel->string('eksternal_id', 100)->nullable()->unique()->after('sumber');
            $tabel->string('sumber_url', 500)->nullable()->after('eksternal_id');
        });
    }
};
