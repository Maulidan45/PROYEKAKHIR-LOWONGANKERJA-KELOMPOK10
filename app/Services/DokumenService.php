<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Penyimpanan terpusat untuk dokumen sensitif (legalitas perusahaan, CV, surat
 * lamaran, ijazah, portofolio, sertifikat).
 *
 * File disimpan di bucket PRIVAT Supabase (disk "dokumen") agar tetap ada di
 * lingkungan serverless (Vercel) yang filesystem-nya read-only dan ephemeral.
 * Data lama yang masih di disk "local" tetap bisa dibaca sebagai fallback.
 */
class DokumenService
{
    /** Nama disk tempat dokumen baru disimpan. */
    private const DISK_UTAMA = 'dokumen';

    /** Disk fallback untuk data lama sebelum migrasi ke cloud. */
    private const DISK_LAMA = 'local';

    /**
     * Simpan berkas unggahan ke bucket privat. Mengembalikan path relatif di dalam bucket.
     */
    public function simpan(UploadedFile $berkas, string $direktori): string
    {
        return $berkas->store($direktori, self::DISK_UTAMA);
    }

    /**
     * Salin berkas default dari profil ke folder lamaran di bucket privat.
     * Mengembalikan path baru, atau null jika sumber tidak ditemukan di disk mana pun.
     *
     * Catatan: disalin lewat get()+put(), bukan copy(), karena endpoint S3 Supabase
     * tidak mengembalikan metadata visibility sehingga copy() antar-objek gagal.
     */
    public function salinDariProfil(string $pathSumber, string $direktoriTujuan, string $kunci): ?string
    {
        $diskSumber = $this->diskYangMemuat($pathSumber);

        if ($diskSumber === null) {
            return null;
        }

        $ekstensi = pathinfo($pathSumber, PATHINFO_EXTENSION) ?: 'pdf';
        $pathTujuan = "{$direktoriTujuan}/{$kunci}-".uniqid().'.'.$ekstensi;

        Storage::disk(self::DISK_UTAMA)->put($pathTujuan, Storage::disk($diskSumber)->get($pathSumber));

        return $pathTujuan;
    }

    /**
     * Hapus dokumen dari semua disk yang mungkin memuatnya (abaikan jika tidak ada).
     *
     * @param  list<string>  $daftarPath
     */
    public function hapus(array $daftarPath): void
    {
        foreach ($daftarPath as $path) {
            if (! is_string($path) || $path === '') {
                continue;
            }

            foreach ($this->daftarDisk() as $disk) {
                try {
                    if (Storage::disk($disk)->exists($path)) {
                        Storage::disk($disk)->delete($path);
                    }
                } catch (Throwable) {
                    // Dokumen yang hilang tidak boleh menggagalkan proses utama.
                }
            }
        }
    }

    /**
     * Periksa apakah dokumen ada di disk mana pun.
     */
    public function ada(?string $path): bool
    {
        return is_string($path) && $path !== '' && $this->diskYangMemuat($path) !== null;
    }

    /**
     * Unduh dokumen sebagai lampiran, dengan cek keberadaan lebih dulu.
     */
    public function unduh(string $path, string $namaUnduhan): StreamedResponse
    {
        $disk = $this->diskYangMemuat($path);

        abort_unless($disk !== null, 404);

        return Storage::disk($disk)->download($path, $namaUnduhan);
    }

    /**
     * Tampilkan dokumen secara inline (pratinjau di browser), dengan cek keberadaan lebih dulu.
     */
    public function pratinjau(string $path, string $namaUnduhan): StreamedResponse
    {
        $disk = $this->diskYangMemuat($path);

        abort_unless($disk !== null, 404);

        return Storage::disk($disk)->response($path, $namaUnduhan, [
            'Content-Disposition' => 'inline; filename="'.$namaUnduhan.'"',
        ]);
    }

    /**
     * Disk pertama yang memuat dokumen, atau null jika tidak ada di mana pun.
     */
    private function diskYangMemuat(string $path): ?string
    {
        foreach ($this->daftarDisk() as $disk) {
            try {
                if (Storage::disk($disk)->exists($path)) {
                    return $disk;
                }
            } catch (Throwable) {
                // Lanjut ke disk berikutnya.
            }
        }

        return null;
    }

    /** @return list<string> */
    private function daftarDisk(): array
    {
        return [self::DISK_UTAMA, self::DISK_LAMA];
    }
}
