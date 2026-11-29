<?php

namespace Tests\Feature;

use App\Models\Opname;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * PBI-026 — toko aktif disimpan di akun (users.active_store_id), teringat lintas
 * halaman, login ulang, dan perangkat.
 */
class TokoAktifTest extends TestCase
{
    use RefreshDatabase;

    private Store $tokoA;
    private Store $tokoB;
    private Store $tokoC;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tokoA = Store::forceCreate(['store_code' => '1', 'name' => 'Toko A', 'area' => 'Area 1']);
        $this->tokoB = Store::forceCreate(['store_code' => '2', 'name' => 'Toko B', 'area' => 'Area 1']);
        $this->tokoC = Store::forceCreate(['store_code' => '3', 'name' => 'Toko C', 'area' => 'Area 2']);

        $this->admin = User::factory()->adminArea()->create(['username' => 'admin_ab']);
        $this->admin->stores()->attach([$this->tokoA->id, $this->tokoB->id], ['assigned_at' => now()]);

        // Satu opname per toko — untuk melihat toko mana yang dipakai halaman Stok Opname
        foreach ([$this->tokoA, $this->tokoB, $this->tokoC] as $t) {
            Opname::forceCreate(['store_id' => $t->id, 'opname_date' => '2026-10-31', 'period_month' => 10,
                'period_year' => 2026, 'period_type' => 'end_month', 'status' => 'draft', 'performed_by' => $this->admin->id]);
        }
    }

    /** Toko pemilik opname yang tampil di halaman Stok Opname (dibuka TANPA store_id). */
    private function tokoDiStokOpname(User $u): array
    {
        $ids = null;
        $this->actingAs($u)->get(route('opname.opnames.index'))->assertOk()
            ->assertViewHas('opnames', function ($p) use (&$ids) {
                $ids = $p->pluck('store_id')->map(fn ($i) => (int) $i)->unique()->sort()->values()->all();
                return true;
            });
        return $ids;
    }

    public function test_kolom_toko_aktif_ada_dan_awalnya_semua_toko(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'active_store_id'));
        $this->assertNull($this->admin->tokoAktif());
        $this->assertSame([$this->tokoA->id, $this->tokoB->id], $this->tokoDiStokOpname($this->admin));
    }

    public function test_toko_tetap_terpilih_setelah_logout_lalu_login_lagi(): void
    {
        $this->post('/login', ['username' => 'admin_ab', 'password' => 'password']);
        $this->get(route('waste.logs.index', ['store_id' => $this->tokoB->id]))->assertOk();
        $this->assertSame($this->tokoB->id, $this->admin->fresh()->active_store_id);

        $this->post('/logout');
        $this->assertGuest();
        $this->post('/login', ['username' => 'admin_ab', 'password' => 'password']);

        // Halaman dibuka tanpa store_id → pemilih toko & datanya tetap Toko B
        $this->get(route('opname.opnames.index'))
            ->assertOk()
            ->assertSee('<option value="' . $this->tokoB->id . '" selected>Toko B</option>', false)
            ->assertViewHas('opnames', fn ($p) => $p->pluck('store_id')->map(fn ($i) => (int) $i)->unique()->values()->all() === [$this->tokoB->id]);
    }

    public function test_pindah_halaman_tanpa_store_id_tetap_memakai_toko_aktif(): void
    {
        // Dipilih di halaman Waste...
        $this->actingAs($this->admin)->get(route('waste.logs.index', ['store_id' => $this->tokoA->id]))->assertOk();
        // ...lalu buka Stok Opname dari menu (tanpa store_id) → tetap Toko A
        $this->assertSame([$this->tokoA->id], $this->tokoDiStokOpname($this->admin));

        // Form Waste baru langsung terisi toko aktif
        $this->actingAs($this->admin)->get(route('waste.logs.create'))->assertOk()
            ->assertSee('<option value="' . $this->tokoA->id . '" selected>', false);
    }

    public function test_memilih_semua_toko_disimpan_sebagai_kosong(): void
    {
        $this->admin->simpanTokoAktif($this->tokoA->id);

        $this->actingAs($this->admin)->get(route('opname.opnames.index', ['store_id' => '']))->assertOk();
        $this->assertNull($this->admin->fresh()->active_store_id);
        $this->assertSame([$this->tokoA->id, $this->tokoB->id], $this->tokoDiStokOpname($this->admin->fresh()));
    }

    public function test_toko_yang_aksesnya_dicabut_tidak_lagi_jadi_toko_aktif(): void
    {
        $this->admin->simpanTokoAktif($this->tokoB->id);
        $this->admin->stores()->detach($this->tokoB->id);

        $u = $this->admin->fresh();
        $this->assertNull($u->tokoAktif());
        $this->assertNull($u->fresh()->active_store_id, 'kolom dikosongkan');
        // Halaman tidak lagi memakai Toko B (dan tidak 403) — kembali ke Semua Toko miliknya
        $this->assertSame([$this->tokoA->id], $this->tokoDiStokOpname($u));
    }

    public function test_tidak_bisa_menyimpan_toko_di_luar_akses_sebagai_toko_aktif(): void
    {
        $this->admin->simpanTokoAktif($this->tokoA->id);

        $this->assertFalse($this->admin->simpanTokoAktif($this->tokoC->id));
        // Lewat URL halaman mana pun (di sini halaman tanpa cek toko) juga diabaikan
        $this->actingAs($this->admin)->get(route('master.ingredients.index', ['store_id' => $this->tokoC->id]))->assertOk();
        $this->actingAs($this->admin)->get(route('opname.opnames.index', ['store_id' => $this->tokoC->id]))->assertForbidden();

        $this->assertSame($this->tokoA->id, $this->admin->fresh()->active_store_id);
    }

    public function test_supervisor_juga_ikut_teringat_tokonya(): void
    {
        $spv = User::factory()->supervisor()->create(['username' => 'spv_ab']);
        $spv->stores()->attach([$this->tokoA->id, $this->tokoB->id], ['assigned_at' => now()]);

        $this->actingAs($spv)->get(route('opname.opnames.index', ['store_id' => $this->tokoB->id]))->assertOk();
        $this->assertSame($this->tokoB->id, $spv->fresh()->active_store_id);
        $this->assertSame([$this->tokoB->id], $this->tokoDiStokOpname($spv->fresh()));
    }

    public function test_request_selain_get_dan_api_internal_tidak_mengubah_toko_aktif(): void
    {
        $this->admin->simpanTokoAktif($this->tokoA->id);

        $this->actingAs($this->admin)->getJson(route('api.opname.system-qty', ['store_id' => $this->tokoB->id, 'date' => '2026-10-31']));
        $this->actingAs($this->admin)->post(route('waste.logs.store'), ['store_id' => $this->tokoB->id]);

        $this->assertSame($this->tokoA->id, $this->admin->fresh()->active_store_id);
    }

    public function test_nama_toko_aktif_tampil_di_header(): void
    {
        $this->admin->simpanTokoAktif($this->tokoB->id);

        $this->actingAs($this->admin)->get(route('master.ingredients.index'))->assertOk()
            ->assertSee('Toko aktif')
            ->assertSee('<option value="' . $this->tokoB->id . '" selected>Toko B</option>', false)
            ->assertDontSee("getItem('sb_store_id')", false)      // tidak lagi dibaca dari browser
            ->assertDontSee("setItem('sb_store_id'", false);
    }
}
