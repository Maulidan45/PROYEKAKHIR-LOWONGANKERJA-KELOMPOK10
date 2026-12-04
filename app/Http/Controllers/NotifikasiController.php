<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class NotifikasiController extends Controller
{
    public function index(Request $permintaan): View
    {
        $daftarNotifikasi = $permintaan->user()->notifications()->latest()->paginate(15);

        return view('notifikasi.index', [
            'daftarNotifikasi' => $daftarNotifikasi,
            'jumlahBelumDibaca' => $permintaan->user()->unreadNotifications()->count(),
        ]);
    }

    public function bacaSemua(Request $permintaan): RedirectResponse
    {
        $permintaan->user()->unreadNotifications()->update(['read_at' => now()]);
        Cache::forget("user:{$permintaan->user()->id}:unread_notif");

        return $this->redirectKeNotifikasi($permintaan)
            ->with('status', 'Semua notifikasi ditandai sudah dibaca.');
    }

    public function bacaSatu(Request $permintaan, string $id): RedirectResponse
    {
        $notifikasi = $permintaan->user()->notifications()->where('id', $id)->firstOrFail();
        $notifikasi->markAsRead();
        Cache::forget("user:{$permintaan->user()->id}:unread_notif");

        $urlTujuan = $notifikasi->data['url'] ?? null;
        if (is_string($urlTujuan) && str_starts_with($urlTujuan, $permintaan->root().'/')) {
            return redirect()->to($urlTujuan);
        }

        return $this->redirectKeNotifikasi($permintaan);
    }

    private function redirectKeNotifikasi(Request $permintaan): RedirectResponse
    {
        $urlSebelumnya = $permintaan->headers->get('referer');
        $akarAplikasi = parse_url($permintaan->root());
        $halamanSebelumnya = is_string($urlSebelumnya) ? parse_url($urlSebelumnya) : false;
        $portAplikasi = ($akarAplikasi['scheme'] ?? null) === 'http' ? 80 : 443;
        $portSebelumnya = ($halamanSebelumnya['scheme'] ?? null) === 'http' ? 80 : 443;

        if (is_array($akarAplikasi) && is_array($halamanSebelumnya)
            && ($akarAplikasi['host'] ?? null) === ($halamanSebelumnya['host'] ?? null)
            && ($akarAplikasi['scheme'] ?? null) === ($halamanSebelumnya['scheme'] ?? null)
            && (int) ($akarAplikasi['port'] ?? $portAplikasi) === (int) ($halamanSebelumnya['port'] ?? $portSebelumnya)
            && (($halamanSebelumnya['path'] ?? '') === '/notifikasi'
                || str_starts_with($halamanSebelumnya['path'] ?? '', '/notifikasi/'))) {
            return redirect()->to($urlSebelumnya);
        }

        return redirect()->route('notifikasi.index');
    }
}
