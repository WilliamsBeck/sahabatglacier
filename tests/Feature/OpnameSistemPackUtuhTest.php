<?php

namespace Tests\Feature;

use App\Models\DailyConfirmation;
use App\Models\DailyUsage;
use App\Models\Ingredient;
use App\Models\IngredientPackaging;
use App\Models\Mutation;
use App\Models\MutationItem;
use App\Models\Opname;
use App\Models\OpnameItem;
use App\Models\Store;
use App\Models\User;
use App\Services\StockBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kasus live (Des 2026, Cendrawasih — Sundae Spoon, 1 dus = 60 pack, 1 pack = 50 pcs):
 * Pencatatan Harian November habis (stok awal 1 dus 19 pack − pakai 49 − transfer 30 = 0),
 * tapi SO 30 Nov menampilkan stok sistem 1 pack & selisih −1 pack. Sebabnya stok sistem
 * diambil dari sisa batch FIFO yang isinya pecahan pack (21 + 28 + 1 pcs) — dijumlah pas
 * 50 pcs = "1 pack" yang fisiknya tidak pernah ada.
 *
 * Aturan yang diminta: SO hanya membandingkan Dus + Pack UTUH fisik vs sistem.
 */
class OpnameSistemPackUtuhTest extends TestCase
{
    use RefreshDatabase;

    private Store $toko;
    private Store $tokoLain;
    private User $admin;
    private Ingredient $sendok;
    private IngredientPackaging $kemasan;
    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->toko     = Store::forceCreate(['store_code' => '1', 'name' => 'Cendrawasih', 'area' => 'Area 1']);
        $this->tokoLain = Store::forceCreate(['store_code' => '2', 'name' => 'Toko Lain', 'area' => 'Area 1']);
        $this->admin    = User::factory()->superAdmin()->create();
        $this->sendok   = Ingredient::forceCreate(['name' => 'Sundae Spoon', 'category' => 'kemasan', 'type' => 'raw', 'unit_base' => 'pcs']);
        $this->kemasan  = IngredientPackaging::forceCreate([
            'ingredient_id' => $this->sendok->id, 'packaging_name' => 'Dus', 'crate_to_pack' => 60, 'pack_to_base' => 50, 'is_active' => true,
        ]);

        // SO akhir Oktober approved: fisik 1 dus 19 pack + 73 pcs eceran (eceran tidak dihitung)
        $so = Opname::forceCreate([
            'store_id' => $this->toko->id, 'opname_date' => '2026-10-31', 'period_month' => 10, 'period_year' => 2026,
            'period_type' => 'end_month', 'status' => 'approved', 'performed_by' => $this->admin->id,
        ]);
        OpnameItem::forceCreate([
            'opname_id' => $so->id, 'ingredient_id' => $this->sendok->id, 'packaging_id' => $this->kemasan->id,
            'system_qty' => 3922, 'physical_crate' => 1, 'physical_pack' => 19, 'physical_base' => 73,
            'physical_qty' => 4023, 'variance' => 101,
        ]);

        // Sisa batch FIFO berupa pecahan pack — inilah yang dulu terbaca "1 pack"
        $this->batch('purchase_zhisheng', '2026-09-28', 6000, 21);
        $this->batch('opening_stock', '2026-10-31', 28, 28, 'Auto-generated dari Opname #' . $so->id);
        $this->batch('opening_stock', '2026-11-30', 1, 1, 'Auto-generated dari Opname #999');

        // November: pemakaian 49 pack (terkonfirmasi) + transfer keluar 30 pack
        foreach (range(1, 20) as $d) {
            $tgl = sprintf('2026-11-%02d', $d);
            DailyUsage::forceCreate(['store_id' => $this->toko->id, 'ingredient_id' => $this->sendok->id,
                'packaging_id' => $this->kemasan->id, 'usage_date' => $tgl,
                'qty_pack' => $d <= 9 ? 3 : 2, 'created_by' => $this->admin->id]);   // 9×3 + 11×2 = 49
            DailyConfirmation::forceCreate(['store_id' => $this->toko->id, 'confirmation_date' => $tgl,
                'confirmed_by' => $this->admin->id]);
        }
        $keluar = Mutation::forceCreate([
            'reference_no' => 'T-' . (++$this->nomor), 'type' => 'sale_internal',
            'source_store_id' => $this->toko->id, 'destination_store_id' => $this->tokoLain->id,
            'transaction_date' => '2026-11-10', 'delivery_date' => '2026-11-10',
            'status' => 'confirmed', 'created_by' => $this->admin->id,
        ]);
        MutationItem::forceCreate([
            'mutation_id' => $keluar->id, 'ingredient_id' => $this->sendok->id, 'packaging_id' => $this->kemasan->id,
            'qty_crate' => 0, 'qty_pack' => 30, 'total_in_base' => 1500, 'price_per_base' => 100,
            'cost_subtotal' => 150000, 'remaining_qty' => 0,
        ]);
    }

    private function batch(string $type, string $tgl, float $masuk, float $sisa, ?string $notes = null): void
    {
        $m = Mutation::forceCreate([
            'reference_no' => 'M-' . (++$this->nomor), 'type' => $type, 'destination_store_id' => $this->toko->id,
            'transaction_date' => $tgl, 'delivery_date' => $tgl, 'status' => 'confirmed',
            'notes' => $notes, 'created_by' => $this->admin->id,
        ]);
        MutationItem::forceCreate([
            'mutation_id' => $m->id, 'ingredient_id' => $this->sendok->id, 'packaging_id' => $this->kemasan->id,
            'qty_crate' => 0, 'qty_pack' => 0, 'total_in_base' => $masuk, 'price_per_base' => 100,
            'cost_subtotal' => $masuk * 100, 'remaining_qty' => $sisa,
        ]);
    }

    private function kunci(): string
    {
        return StockBalanceService::key($this->sendok->id, $this->kemasan->id);
    }

    public function test_stok_sistem_mengikuti_pack_utuh_so_terakhir_bukan_pecahan_batch(): void
    {
        // 1 dus 19 pack (3950) − pakai 49 pack (2450) − transfer 30 pack (1500) = 0.
        // Batch penyesuaian opname (28 & 1 pcs) TIDAK ikut — sudah tercermin di hitungan fisik SO.
        $sistem = StockBalanceService::sistemPackUtuh($this->toko->id, '2026-11-30');
        $this->assertEqualsWithDelta(0.0, $sistem[$this->kunci()], 0.0001);
    }

    public function test_form_so_menampilkan_sistem_nol_bukan_satu_pack(): void
    {
        $baris = collect($this->actingAs($this->admin)
            ->getJson(route('api.opname.system-qty', ['store_id' => $this->toko->id, 'date' => '2026-11-30']))
            ->assertOk()->json())
            ->firstWhere('packaging_id', $this->kemasan->id);

        $this->assertNotNull($baris);
        $this->assertEqualsWithDelta(0.0, (float) $baris['system_qty'], 0.0001);
    }

    public function test_selisih_hanya_dus_pack_utuh_eceran_fisik_diabaikan(): void
    {
        // Fisik 0 dus 0 pack + 49 pcs (pack terbuka), sistem 0 → selisih 0 (bukan −1 pack / +49 pcs)
        $this->actingAs($this->admin)->post(route('opname.opnames.store'), [
            'store_id' => $this->toko->id, 'opname_date' => '2026-11-30', 'period_type' => 'end_month',
            'items' => ['pkg_' . $this->kemasan->id => ['physical_crate' => '', 'physical_pack' => '', 'physical_base' => 49]],
        ])->assertRedirect();

        $item = Opname::where('period_month', 11)->first()->items()->where('packaging_id', $this->kemasan->id)->first();
        $this->assertEqualsWithDelta(0.0, (float) $item->system_qty, 0.0001);
        $this->assertEqualsWithDelta(49.0, (float) $item->physical_qty, 0.0001);   // eceran tetap tercatat
        $this->assertEqualsWithDelta(0.0, (float) $item->variance, 0.0001);
    }

    public function test_selisih_pack_utuh_tetap_terhitung(): void
    {
        // Fisik 2 pack + 10 pcs vs sistem 0 → selisih +2 pack (100 pcs), eceran 10 pcs tidak ikut
        $this->actingAs($this->admin)->post(route('opname.opnames.store'), [
            'store_id' => $this->toko->id, 'opname_date' => '2026-11-30', 'period_type' => 'end_month',
            'items' => ['pkg_' . $this->kemasan->id => ['physical_crate' => '', 'physical_pack' => 2, 'physical_base' => 10]],
        ])->assertRedirect();

        $item = Opname::where('period_month', 11)->first()->items()->where('packaging_id', $this->kemasan->id)->first();
        $this->assertEqualsWithDelta(100.0, (float) $item->variance, 0.0001);
    }

    public function test_pencatatan_harian_dan_so_sama_walau_eceran_so_lalu_lebih_dari_satu_pack(): void
    {
        // Kasus live Cup 500 (Frosted): 1 dus = 20 pack, 1 pack = 50 pcs. SO Oktober diisi
        // "2 dus 5 pack + 51 pcs". Eceran diabaikan berapa pun → patokan 45 pack.
        // Pemakaian November 31 pack → stok sistem 14 pack, di SO MAUPUN Pencatatan Harian.
        // Dulu Pencatatan Harian 15 pack (dari sisa batch yang memuat 51 pcs eceran).
        \Carbon\Carbon::setTestNow('2026-12-10 10:00:00');
        $cup = Ingredient::forceCreate(['name' => 'Cup 500 (Frosted)', 'category' => 'kemasan', 'type' => 'raw', 'unit_base' => 'pcs']);
        $pkg = IngredientPackaging::forceCreate([
            'ingredient_id' => $cup->id, 'packaging_name' => 'Dus', 'crate_to_pack' => 20, 'pack_to_base' => 50, 'is_active' => true,
        ]);
        $soOkt = Opname::where('period_month', 10)->first();
        OpnameItem::forceCreate([
            'opname_id' => $soOkt->id, 'ingredient_id' => $cup->id, 'packaging_id' => $pkg->id,
            'system_qty' => 2311, 'physical_crate' => 2, 'physical_pack' => 5, 'physical_base' => 51,
            'physical_qty' => 2301, 'variance' => -10,
        ]);
        $m = Mutation::forceCreate([
            'reference_no' => 'C-1', 'type' => 'purchase_zhisheng', 'destination_store_id' => $this->toko->id,
            'transaction_date' => '2026-09-28', 'delivery_date' => '2026-09-28', 'status' => 'confirmed', 'created_by' => $this->admin->id,
        ]);
        MutationItem::forceCreate([
            'mutation_id' => $m->id, 'ingredient_id' => $cup->id, 'packaging_id' => $pkg->id, 'qty_crate' => 3, 'qty_pack' => 0,
            'total_in_base' => 3000, 'price_per_base' => 100, 'cost_subtotal' => 300000, 'remaining_qty' => 751,
        ]);
        // 31 pack: 1 pack/hari tgl 1–27 + 4 pack tgl 28. (Tgl 30 sengaja tidak dipakai: SQLite
        // tes menyimpan kolom date sbg '2026-11-30 00:00:00' sehingga <= '2026-11-30' gagal —
        // di MySQL produksi tidak terjadi.)
        foreach (range(1, 28) as $n) {
            DailyUsage::forceCreate(['store_id' => $this->toko->id, 'ingredient_id' => $cup->id, 'packaging_id' => $pkg->id,
                'usage_date' => sprintf('2026-11-%02d', $n), 'qty_pack' => $n === 28 ? 4 : 1, 'created_by' => $this->admin->id]);
        }
        foreach (range(21, 28) as $d) {   // tgl 1–20 sudah dikonfirmasi di setUp
            DailyConfirmation::forceCreate(['store_id' => $this->toko->id, 'confirmation_date' => sprintf('2026-11-%02d', $d),
                'confirmed_by' => $this->admin->id]);
        }

        $kunci = StockBalanceService::key($cup->id, $pkg->id);
        $this->assertEqualsWithDelta(700.0, StockBalanceService::sistemPackUtuh($this->toko->id, '2026-11-30')[$kunci], 0.0001);

        $akhir = $this->actingAs($this->admin)
            ->get(route('inventory.daily-ledger.index', ['store_id' => $this->toko->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()->viewData('closingBreakdown');
        $this->assertEqualsWithDelta(700.0, (float) $akhir[$cup->id][$pkg->id], 0.0001);
        \Carbon\Carbon::setTestNow();
    }

    public function test_so_sudah_approved_stok_akhir_pencatatan_harian_tetap_sama_dgn_stok_sistem_so(): void
    {
        // Kasus live Peach Jam Tanjung Duren Nov 2026: SO approved, sistem 1 dus 9 pack,
        // fisik 1 dus 10 pack. Dulu stok akhir Pencatatan Harian = fisik (1 dus 10 pack)
        // sehingga tidak sama dgn stok sistem SO. Sekarang stok akhir = stok sistem SO.
        \Carbon\Carbon::setTestNow('2026-12-11 10:00:00');
        $so = Opname::forceCreate([
            'store_id' => $this->toko->id, 'opname_date' => '2026-11-30', 'period_month' => 11, 'period_year' => 2026,
            'period_type' => 'end_month', 'status' => 'approved', 'performed_by' => $this->admin->id,
        ]);
        OpnameItem::forceCreate([
            'opname_id' => $so->id, 'ingredient_id' => $this->sendok->id, 'packaging_id' => $this->kemasan->id,
            'system_qty' => 0, 'physical_crate' => 0, 'physical_pack' => 1, 'physical_base' => 0,
            'physical_qty' => 50, 'variance' => 50,
        ]);

        $akhir = $this->actingAs($this->admin)
            ->get(route('inventory.daily-ledger.index', ['store_id' => $this->toko->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()->viewData('closingBreakdown');
        $this->assertEqualsWithDelta(0.0, (float) $akhir[$this->sendok->id][$this->kemasan->id], 0.0001);

        // Stok awal Desember tetap = hitungan FISIK SO November (1 pack)
        $awal = $this->actingAs($this->admin)
            ->get(route('inventory.daily-ledger.index', ['store_id' => $this->toko->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()->viewData('tableData');
        $this->assertEqualsWithDelta(50.0, (float) $awal[$this->sendok->id]['opening_base'], 0.0001);
        \Carbon\Carbon::setTestNow();
    }

    public function test_toko_tanpa_so_approved_tetap_memakai_cara_lama(): void
    {
        $this->assertNull(StockBalanceService::sistemPackUtuh($this->tokoLain->id, '2026-11-30'));
    }
}
