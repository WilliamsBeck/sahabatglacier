<?php
namespace App\Services;

use App\Models\{MutationItem, DailyUsage, IngredientPackaging, WasteLogItem, Opname, OpnameItem};

/**
 * Saldo stok teoretis per (bahan × kemasan) — dipakai bareng oleh:
 *   - Stok Opname  : kolom "Stok Sistem"
 *   - Saldo Stok   : saldo bertanda (boleh minus)
 *   - Pencatatan Harian : stok akhir bulan berjalan & STOK AWAL bulan berikutnya
 *
 * Sengaja SATU sumber rumus. Dulu Pencatatan Harian menghitung stok awal dengan
 * rumusnya sendiri (masuk − keluar − pemakaian) yang MELEWATKAN waste dan selisih
 * negatif opname, memakai satu kemasan saja per bahan, dan membuang saldo minus.
 * Akibatnya "stok akhir Agustus" tidak sama dengan "stok awal September" selama
 * opname belum di-approve.
 */
class StockBalanceService
{
    /** Kunci peta: bahan-kemasan (kemasan null → 0). */
    public static function key($ingredientId, $packagingId): string
    {
        return $ingredientId . '-' . ($packagingId ?: 0);
    }

    /**
     * @param  string $asOfDate     batas tanggal (inklusif)
     * @param  bool   $tanpaOpname  true = abaikan penyesuaian dari opname approved (batch
     *                              opening_stock "Auto-generated dari Opname #…" & selisih
     *                              negatif opname) — dipakai sistemPackUtuh(), yang sudah
     *                              berpatokan langsung pada hitungan fisik opname.
     * @return array{0: array<string,float>, 1: array<string,float>} [diterima, terpakai]
     */
    public static function receivedDemandMaps(int $storeId, string $asOfDate, bool $tanpaOpname = false): array
    {
        $K = fn($i, $p) => self::key($i, $p);
        $recv = []; $dem = [];

        // Masuk: semua mutasi confirmed yang tujuannya toko ini — diakui saat DITERIMA
        foreach (MutationItem::whereHas('mutation', fn($q) =>
                    $q->where('destination_store_id', $storeId)->where('status', 'confirmed')
                      ->whereRaw(StockRecognition::sqlMasuk() . ' <= ?', [$asOfDate])
                      ->when($tanpaOpname, fn($q) => $q->where(fn($w) => $w
                          ->where('type', '<>', 'opening_stock')
                          ->orWhereNull('notes')
                          ->orWhere('notes', 'not like', 'Auto-generated dari Opname #%')))
                )
                ->selectRaw('ingredient_id, packaging_id, SUM(total_in_base) t')
                ->groupBy('ingredient_id', 'packaging_id')->get() as $r) {
            $recv[$K($r->ingredient_id, $r->packaging_id)] = (float) $r->t;
        }

        // Keluar: transfer internal & penjualan eksternal keluar — diakui saat DIKIRIM.
        // Barang yang sudah dikirim tapi belum tiba TIDAK lagi dihitung sebagai stok
        // toko pengirim (lihat StockRecognition).
        foreach (MutationItem::whereHas('mutation', fn($q) =>
                    $q->where('source_store_id', $storeId)->where('status', 'confirmed')
                      ->whereIn('type', StockRecognition::KELUAR)
                      ->whereRaw(StockRecognition::sqlKeluar() . ' <= ?', [$asOfDate])
                )
                ->selectRaw('ingredient_id, packaging_id, SUM(total_in_base) t')
                ->groupBy('ingredient_id', 'packaging_id')->get() as $r) {
            $k = $K($r->ingredient_id, $r->packaging_id); $dem[$k] = ($dem[$k] ?? 0) + (float) $r->t;
        }

        $pkgConvAll = IngredientPackaging::all()->keyBy('id');

        // Pemakaian harian — HANYA yang tanggalnya sudah dikonfirmasi
        foreach (DailyUsage::where('store_id', $storeId)->where('qty_pack', '>', 0)
                ->where('usage_date', '<=', $asOfDate)
                ->whereExists(fn($q) => $q->from('daily_confirmations')
                    ->whereColumn('daily_confirmations.store_id', 'daily_usages.store_id')
                    ->whereColumn('daily_confirmations.confirmation_date', 'daily_usages.usage_date'))
                ->selectRaw('ingredient_id, packaging_id, SUM(qty_pack) p')
                ->groupBy('ingredient_id', 'packaging_id')->get() as $r) {
            $ptbU = ($r->packaging_id && $pkgConvAll->has($r->packaging_id))
                ? (float) $pkgConvAll[$r->packaging_id]->pack_to_base : 1;
            $k = $K($r->ingredient_id, $r->packaging_id); $dem[$k] = ($dem[$k] ?? 0) + (float) $r->p * $ptbU;
        }

        // Waste (bahan baku)
        foreach (WasteLogItem::query()
                ->join('waste_logs', 'waste_logs.id', '=', 'waste_log_items.waste_log_id')
                ->where('waste_logs.store_id', $storeId)->where('waste_log_items.source_type', 'raw')
                ->where('waste_logs.waste_date', '<=', $asOfDate)
                ->selectRaw('waste_log_items.ingredient_id ing, waste_log_items.packaging_id pkg,
                             SUM(waste_log_items.qty_crate) c, SUM(waste_log_items.qty_pack) p, SUM(waste_log_items.qty_base) b')
                ->groupBy('waste_log_items.ingredient_id', 'waste_log_items.packaging_id')->get() as $r) {
            $base = ($r->pkg && $pkgConvAll->has($r->pkg))
                ? ((float) $r->c * (float) $pkgConvAll[$r->pkg]->crate_to_pack * (float) $pkgConvAll[$r->pkg]->pack_to_base
                   + (float) $r->p * (float) $pkgConvAll[$r->pkg]->pack_to_base)
                : (float) $r->b;
            $k = $K($r->ing, $r->pkg); $dem[$k] = ($dem[$k] ?? 0) + $base;
        }

        // Opname approved: selisih NEGATIF ikut mengurangi stok
        if (!$tanpaOpname) foreach (OpnameItem::query()
                ->join('opnames', 'opnames.id', '=', 'opname_items.opname_id')
                ->where('opnames.store_id', $storeId)->where('opnames.status', 'approved')
                ->where('opnames.opname_date', '<=', $asOfDate)
                ->where('opname_items.variance', '<', 0)
                ->selectRaw('opname_items.ingredient_id ing, opname_items.packaging_id pkg, SUM(opname_items.variance) v')
                ->groupBy('opname_items.ingredient_id', 'opname_items.packaging_id')->get() as $r) {
            $k = $K($r->ing, $r->pkg); $dem[$k] = ($dem[$k] ?? 0) + abs((float) $r->v);
        }

        return [$recv, $dem];
    }

    /**
     * STOK SISTEM untuk Stok Opname — PACK UTUH, per (bahan × kemasan) per tanggal.
     *
     * Berpatokan pada opname approved TERAKHIR yang periodenya berakhir sebelum
     * $asOfDate: Dus + Pack fisik opname itu (eceran pcs/gr DIBUANG), lalu + masuk
     * − keluar − pemakaian − waste sesudah akhir periodenya. Sama persis dengan cara
     * Pencatatan Harian menghitung stok awal/akhir.
     *
     * Kenapa tidak dari sisa batch FIFO: sisa batch bisa berisi pecahan pack
     * (eceran dari batch penyesuaian opname, sisa pack yang sudah dibuka) yang
     * tersebar di beberapa batch. Dijumlah, pecahan itu bisa genap jadi "1 pack"
     * yang fisiknya tidak pernah ada — SO lalu menampilkan selisih −1 pack palsu
     * padahal Pencatatan Harian sudah 0.
     *
     * @return array<string,float>|null  key "ingId-pkgId"; null = belum ada opname
     *                                   approved sebagai patokan (pakai cara lama).
     */
    public static function sistemPackUtuh(int $storeId, string $asOfDate): ?array
    {
        $acuan = null; $batas = null;
        foreach (Opname::where('store_id', $storeId)->where('status', 'approved')
                    ->get(['id', 'period_month', 'period_year', 'period_type']) as $o) {
            $akhir = $o->akhirPeriode()->toDateString();
            if ($akhir >= $asOfDate) continue;
            if ($batas === null || $akhir > $batas || ($akhir === $batas && $o->id > $acuan->id)) {
                $acuan = $o; $batas = $akhir;
            }
        }
        if (!$acuan) return null;

        $saldo = [];
        foreach (OpnameItem::with('packaging')->where('opname_id', $acuan->id)->get() as $i) {
            $pkg = $i->packaging;
            $ptb = $pkg ? (float) $pkg->pack_to_base : 0;
            $qty = ($pkg && $ptb > 0)
                ? (int) ($i->physical_crate ?? 0) * (float) $pkg->crate_to_pack * $ptb
                  + (int) ($i->physical_pack ?? 0) * $ptb
                : (float) $i->physical_qty;
            $k = self::key($i->ingredient_id, $i->packaging_id);
            $saldo[$k] = ($saldo[$k] ?? 0) + $qty;
        }

        // Transaksi SESUDAH akhir periode patokan s/d $asOfDate = selisih dua peta.
        [$recvNow, $demNow]   = self::receivedDemandMaps($storeId, $asOfDate, true);
        [$recvAwal, $demAwal] = self::receivedDemandMaps($storeId, $batas, true);
        $keys = array_unique(array_merge(array_keys($recvNow), array_keys($demNow)));
        foreach ($keys as $k) {
            $masuk  = (float) ($recvNow[$k] ?? 0) - (float) ($recvAwal[$k] ?? 0);
            $keluar = (float) ($demNow[$k]  ?? 0) - (float) ($demAwal[$k]  ?? 0);
            if (abs($masuk) < 0.0001 && abs($keluar) < 0.0001) continue;
            $saldo[$k] = ($saldo[$k] ?? 0) + $masuk - $keluar;
        }
        return $saldo;
    }

    /**
     * Saldo yang DITAMPILKAN sebagai stok sistem (SO, stok akhir & carry-over Pencatatan
     * Harian): pack utuh berpatokan SO approved terakhir; bila toko belum punya SO
     * approved, saldo bertanda biasa. Satu pintu supaya SO & Pencatatan Harian tidak
     * bisa berbeda.
     */
    public static function saldoPackUtuh(int $storeId, string $asOfDate): array
    {
        return self::sistemPackUtuh($storeId, $asOfDate) ?? self::saldoPerKemasan($storeId, $asOfDate);
    }

    /** Saldo bertanda (boleh minus) per (bahan × kemasan) sampai tanggal tertentu. */
    public static function saldoPerKemasan(int $storeId, string $asOfDate): array
    {
        [$recv, $dem] = self::receivedDemandMaps($storeId, $asOfDate);
        $saldo = [];
        foreach (array_unique(array_merge(array_keys($recv), array_keys($dem))) as $k) {
            $saldo[$k] = (float) ($recv[$k] ?? 0) - (float) ($dem[$k] ?? 0);
        }
        return $saldo;
    }
}
