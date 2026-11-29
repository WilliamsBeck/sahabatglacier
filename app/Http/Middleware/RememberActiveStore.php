<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Toko aktif (PBI-026) — disimpan di AKUN (users.active_store_id), bukan di browser.
 *
 * 1. MENYIMPAN: setiap kali halaman dibuka dengan ?store_id= (pemilih toko di topbar,
 *    filter toko di halaman, atau link), pilihan itu disimpan sebagai toko aktif.
 *    ?store_id= kosong = "Semua Toko". Toko di luar akses user diabaikan.
 *
 * 2. MEMAKAI: halaman yang punya filter toko (daftar di HALAMAN_IKUT_TOKO_AKTIF),
 *    bila dibuka TANPA store_id, mendapat toko aktif sebagai store_id — sehingga
 *    controller, isian filter, dan link ekspor di halaman itu semuanya memakai toko
 *    yang sama tanpa perlu diubah satu per satu. Toko aktif "Semua Toko" → tidak
 *    diisi apa-apa; halaman wajib-satu-toko memakai toko pertama (di controllernya).
 *
 * Hanya GET halaman biasa: form (POST/PUT/DELETE), AJAX/JSON, dan api-internal tidak
 * disentuh — di sana store_id adalah DATA yang dikirim, bukan pilihan tampilan.
 */
class RememberActiveStore
{
    /**
     * Route (GET) yang membaca store_id sebagai filter/pilihan toko — sudah dicek
     * controllernya satu per satu. Halaman multi-toko (hpp.compare, hpp.trend: store_ids[])
     * dan master data (resep: store_id = versi resep) sengaja tidak ikut.
     */
    public const HALAMAN_IKUT_TOKO_AKTIF = [
        'dashboard',
        // Inventori
        'inventory.mutations.index', 'inventory.mutations.export',
        'inventory.stocks.index',
        'inventory.ledger.index', 'inventory.ledger.export',
        'inventory.daily-ledger.index',
        // Produksi
        'production.logs.index', 'production.logs.export', 'production.analysis',
        // Waste
        'waste.logs.index', 'waste.logs.export', 'waste.logs.create',
        // Stok Opname
        'opname.opnames.index', 'opname.opnames.create',
        // Penjualan & HPP
        'sales.monthly.index', 'sales.monthly.export', 'sales.monthly.create',
        'sales.hpp.index', 'sales.hpp.cone-cup', 'sales.hpp.export', 'sales.hpp.print',
        // Rencana Order
        'order-planning.index',
        // Laporan
        // (reports.ringkasan tidak ikut: laporan perbandingan SEMUA toko, tanpa filter toko)
        'reports.purchase', 'reports.waste',
        'reports.export.waste', 'reports.export.purchase', 'reports.export.hpp',
        'reports.laporan.menu-terjual', 'reports.laporan.menu-terjual.export',
        'reports.laporan.hpp', 'reports.laporan.hpp.export',
        'reports.laporan.waste', 'reports.laporan.waste.export',
        'reports.laporan.produksi', 'reports.laporan.produksi.export',
        'reports.laporan.mutasi-stok', 'reports.laporan.mutasi-stok.export',
    ];

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user || !$request->isMethod('GET') || $request->expectsJson() || $request->ajax()
            || $request->is('api-internal/*', 'notifications-api', 'notifications-api/*')) {
            return $next($request);
        }

        if ($request->query->has('store_id')) {
            // Dipilih eksplisit. '' sudah diubah jadi null oleh ConvertEmptyStringsToNull.
            $raw = $request->query('store_id');
            if ($raw === null || $raw === '') {
                $user->simpanTokoAktif(null);                       // Semua Toko
            } elseif (is_string($raw) && ctype_digit($raw)) {
                $user->simpanTokoAktif((int) $raw);                 // ditolak bila bukan aksesnya
            }
        } elseif (in_array($request->route()?->getName(), self::HALAMAN_IKUT_TOKO_AKTIF, true)) {
            if ($id = $user->tokoAktifId()) {
                $request->query->set('store_id', (string) $id);
                $request->merge(['store_id' => (string) $id]);
            }
        }

        return $next($request);
    }
}
