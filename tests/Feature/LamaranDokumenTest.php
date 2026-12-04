<?php

namespace Tests\Feature;

use App\Models\Lowongan;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LamaranDokumenTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function dataPelamar(): array
    {
        return ['nama_lengkap' => 'Nama Pelamar', 'email' => 'pelamar@example.test', 'telepon' => '08123456789',
            'tempat_lahir' => 'Bandung', 'tanggal_lahir' => '2000-05-10', 'jenis_kelamin' => 'Perempuan', 'domisili' => 'Bandung',
            'pendidikan_terakhir' => 'S1', 'pengalaman_kerja' => 'Administrasi', 'keahlian' => 'Pengarsipan'];
    }

    public function test_dokumen_profil_yang_hilang_tidak_menghasilkan_lamaran_tidak_lengkap(): void
    {
        $disk = Storage::fake('dokumen');
        Storage::fake('local');
        $akun = User::factory()->create(['role' => 'user', 'profil_pendaftaran' => ['surat_lamaran_default_path' => 'profil/surat.pdf']]);
        $lowongan = Lowongan::factory()->create();

        $this->actingAs($akun)->post(route('lamaran.store', $lowongan), $this->dataPelamar() + [
            'cv' => UploadedFile::fake()->create('cv.pdf', 2, 'application/pdf'),
            'ijazah' => UploadedFile::fake()->create('ijazah.pdf', 2, 'application/pdf'),
        ])->assertSessionHasErrors('surat_lamaran');

        $this->assertDatabaseEmpty('lamarans');
        $this->assertSame([], $disk->allFiles());
    }

    public function test_lamaran_lengkap_menyimpan_riwayat_dan_dokumen_privat(): void
    {
        $disk = Storage::fake('dokumen');
        Storage::fake('local');
        $akun = User::factory()->create(['role' => 'user']);
        $lowongan = Lowongan::factory()->create();

        $this->actingAs($akun)->post(route('lamaran.store', $lowongan), $this->dataPelamar() + [
            'cv' => UploadedFile::fake()->create('cv.pdf', 2, 'application/pdf'),
            'surat_lamaran' => UploadedFile::fake()->create('surat.pdf', 2, 'application/pdf'),
            'ijazah' => UploadedFile::fake()->create('ijazah.pdf', 2, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $lamaran = $akun->lamarans()->sole();
        $this->assertSame('Lamaran Terkirim', $lamaran->status);
        $this->assertSame('Lamaran Terkirim', $lamaran->riwayats()->sole()->status_baru);
        $disk->assertExists([$lamaran->cv_path, $lamaran->surat_lamaran_path, $lamaran->ijazah_path]);
        $this->actingAs(User::factory()->create())->get(route('lamaran.cv', $lamaran))->assertForbidden();
    }
}
