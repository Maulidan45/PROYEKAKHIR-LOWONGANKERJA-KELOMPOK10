<?php

namespace App\Http\Controllers;

use App\Http\Requests\PermintaanPendaftaran;
use App\Models\Kategori;
use App\Models\Lowongan;
use App\Models\User;
use App\Services\WilayahService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class AutentikasiController extends Controller
{
    public function daftar(PermintaanPendaftaran $permintaan): RedirectResponse
    {
        $data = $permintaan->validated();
        $pengguna = new User;
        $pengguna->fill(Arr::only($data, ['name', 'email', 'password']));
        $pengguna->role = $data['role'];
        $pengguna->status_verifikasi = $data['role'] === 'perusahaan' ? 'Belum Diajukan' : 'Terverifikasi';
        $pengguna->profil_pendaftaran = Arr::except($data, ['name', 'email', 'password', 'role']);
        try {
            $pengguna->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email sudah terdaftar. Silakan masuk.']);
        }

        Auth::login($pengguna);
        $permintaan->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function masuk(Request $permintaan): RedirectResponse
    {
        if (is_string($permintaan->input('email'))) {
            $permintaan->merge(['email' => strtolower(trim($permintaan->input('email')))]);
        }

        $kredensial = $permintaan->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1000'],
        ], ['required' => ':attribute wajib diisi.', 'string' => ':attribute harus berupa teks.', 'max.string' => ':attribute maksimal :max karakter.', 'email.email' => 'Masukkan alamat email yang valid.'],
            ['email' => 'Email', 'password' => 'Kata sandi']);

        if (strlen($kredensial['password']) > 72 || str_contains($kredensial['password'], "\0") || ! Auth::attempt($kredensial)) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak cocok.']);
        }

        $penggunaLogin = Auth::user();
        if ($penggunaLogin?->is_banned) {
            $alasan = $penggunaLogin->alasan_ban ? " Alasan: {$penggunaLogin->alasan_ban}" : '';
            Auth::logout();
            $permintaan->session()->invalidate();
            $permintaan->session()->regenerateToken();

            throw ValidationException::withMessages(['email' => "Akun Anda telah dibanned oleh admin.{$alasan}"]);
        }

        $permintaan->session()->regenerate();

        return redirect()->route('dashboard');
    }

    /**
     * Kolom lowongan yang benar-benar dipakai kartu katalog, agar data yang ditransfer minimal.
     *
     * @var list<string>
     */
    private const KOLOM_KARTU = ['id', 'kategori_id', 'perusahaan_id', 'judul', 'lokasi', 'tipe_kerja', 'gaji_min', 'gaji_max', 'sumber', 'eksternal_id', 'iklan_sampai', 'iklan_paket', 'created_at'];

    /**
     * Data pendukung katalog (kategori, provinsi, negara) yang jarang berubah sehingga aman di-cache.
     * Model disimpan sebagai array murni agar aman di-serialize, lalu di-hydrate kembali menjadi Collection.
     *
     * @return array{daftarKategori: Collection<int, Kategori>, daftarProvinsi: list<array{id: string, nama: string}>, daftarNegara: list<array{id: string, nama: string, kata_kunci: list<string>}>}
     */
    public static function dataPendukungKatalog(WilayahService $wilayah): array
    {
        $pendukung = Cache::remember('katalog.pendukung.v3', now()->addHours(6), static fn (): array => [
            'daftarKategori' => Kategori::orderBy('nama')->get(['id', 'nama'])->map(fn (Kategori $k): array => ['id' => $k->id, 'nama' => $k->nama])->all(),
            'daftarProvinsi' => $wilayah->daftarProvinsi(),
            'daftarNegara' => $wilayah->daftarNegaraTersedia(Lowongan::terbuka()->pluck('lokasi')),
        ]);

        return [
            'daftarKategori' => Kategori::hydrate($pendukung['daftarKategori']),
            'daftarProvinsi' => $pendukung['daftarProvinsi'],
            'daftarNegara' => $pendukung['daftarNegara'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function dataKatalog(Request $permintaan, WilayahService $wilayah): array
    {
        $penyaring = $permintaan->validate([
            'kata_kunci' => ['nullable', 'string', 'max:150', 'not_regex:/<\s*script\b/i'],
            'kategori' => ['nullable', 'integer', 'exists:kategoris,id'],
            'tipe' => ['nullable', 'in:Penuh waktu,Paruh waktu,Magang,Jarak jauh'],
            'wilayah' => ['nullable', 'string', 'max:20', 'regex:/^(\d+|n-[a-z-]+)$/'],
            'provinsi' => ['nullable', 'string', 'max:10', 'regex:/^\d+$/'],
            'lokasi' => ['nullable', 'string', 'max:100'],
            'gaji_min' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'urutkan' => ['nullable', 'in:terbaru,gaji_tertinggi,batas_terdekat'],
        ]);

        $kueri = Lowongan::terbuka()
            ->select(self::KOLOM_KARTU)
            ->with(['kategori:id,nama', 'perusahaan:id,name,foto_profil_path'])
            ->saring($penyaring, $wilayah);

        $lowonganTersimpanIds = $permintaan->user()?->role === 'user'
            ? $permintaan->user()->lowonganTersimpan()->pluck('lowongan_id')->all()
            : [];

        return [
            'daftarLowongan' => self::paginateDenganTotalTercache($kueri, $penyaring, $permintaan->query(), 12),
            ...self::dataPendukungKatalog($wilayah),
            'lowonganTersimpanIds' => $lowonganTersimpanIds,
            'cari' => $penyaring['kata_kunci'] ?? '',
            'kategori' => (string) ($penyaring['kategori'] ?? ''),
            'tipe' => $penyaring['tipe'] ?? '',
            'wilayah' => (string) ($penyaring['wilayah'] ?? $penyaring['provinsi'] ?? ''),
            'lokasi' => $penyaring['lokasi'] ?? '',
            'gajiMin' => (string) ($penyaring['gaji_min'] ?? ''),
            'urutkan' => (string) ($penyaring['urutkan'] ?? 'terbaru'),
        ];
    }

    /**
     * paginate() menjalankan COUNT(*) terpisah tiap request (~500 ms karena latensi ke database remote).
     * Total per kombinasi filter di-cache singkat sehingga navigasi antar halaman tidak mengulang count.
     *
     * @param  array<string, mixed>  $penyaring
     * @param  array<string, mixed>  $querystring
     */
    private static function paginateDenganTotalTercache(Builder $kueri, array $penyaring, array $querystring, int $perHalaman): LengthAwarePaginator
    {
        $kunciDasar = md5(json_encode(array_filter($penyaring, fn (mixed $v): bool => $v !== null && $v !== '')));
        $halaman = LengthAwarePaginator::resolveCurrentPage('page');

        $ambilHalaman = static function (int $nomor) use ($kueri, $perHalaman, $kunciDasar): Collection {
            $data = Cache::remember("katalog.halaman.v2.{$kunciDasar}.{$nomor}", now()->addMinutes(2), static fn (): array => $kueri->forPage($nomor, $perHalaman)->get()
                ->map(fn (Lowongan $l): array => [
                    'lowongan' => $l->attributesToArray(),
                    'kategori' => $l->kategori?->only(['id', 'nama']),
                    'perusahaan' => $l->perusahaan?->only(['id', 'name', 'foto_profil_path']),
                ])
                ->all());

            $koleksi = new Collection;
            foreach ($data as $baris) {
                $lowongan = (new Lowongan)->newFromBuilder($baris['lowongan']);
                $lowongan->setRelation('kategori', $baris['kategori'] !== null ? (new Kategori)->newFromBuilder($baris['kategori']) : null);
                $lowongan->setRelation('perusahaan', $baris['perusahaan'] !== null ? (new User)->newFromBuilder($baris['perusahaan']) : null);
                $koleksi->push($lowongan);
            }

            return $koleksi;
        };

        $hasil = $ambilHalaman($halaman);

        if ($hasil->isEmpty() && $halaman > 1) {
            $halaman = 1;
            $hasil = $ambilHalaman(1);
        }

        $total = Cache::remember("katalog.total.v2.{$kunciDasar}", now()->addMinutes(5), fn (): int => (clone $kueri)->toBase()->count());

        return new LengthAwarePaginator($hasil, $total, $perHalaman, $halaman, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'query' => $querystring,
        ]);
    }

    public function keluar(Request $permintaan): RedirectResponse
    {
        Auth::logout();
        $permintaan->session()->invalidate();
        $permintaan->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Kamu sudah keluar dari akun.');
    }
}
