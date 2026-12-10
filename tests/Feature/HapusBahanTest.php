<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\IngredientComposition;
use App\Models\ProductionLog;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HapusBahanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Ingredient $boba;
    private Ingredient $gula;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->superAdmin()->create();
        $this->boba  = $this->bahan('Boba', 'raw');
        $this->gula  = $this->bahan('Gula', 'raw');
    }

    private function bahan(string $nama, string $tipe): Ingredient
    {
        return Ingredient::forceCreate([
            'name' => $nama, 'category' => 'solid', 'type' => $tipe, 'unit_base' => 'gram', 'is_active' => true,
        ]);
    }

    private function semiDenganKomposisi(string $nama): Ingredient
    {
        $semi = $this->bahan($nama, 'semi_finished');
        IngredientComposition::forceCreate(['parent_id' => $semi->id, 'child_id' => $this->boba->id, 'qty_needed' => 1]);
        IngredientComposition::forceCreate(['parent_id' => $semi->id, 'child_id' => $this->gula->id, 'qty_needed' => 0.3]);
        return $semi;
    }

    public function test_bahan_setengah_jadi_yang_belum_pernah_dipakai_bisa_dihapus_beserta_komposisinya(): void
    {
        $semi = $this->semiDenganKomposisi('Boba - Modif Sugar 300');

        $this->actingAs($this->admin)
            ->delete(route('master.ingredients.destroy', $semi))
            ->assertSessionHas('success', 'Bahan dihapus.');

        $this->assertDatabaseMissing('ingredients', ['id' => $semi->id]);
        $this->assertDatabaseMissing('ingredient_compositions', ['parent_id' => $semi->id]);
        // Bahan baku penyusunnya tetap ada
        $this->assertDatabaseHas('ingredients', ['id' => $this->boba->id]);
        $this->assertDatabaseHas('ingredients', ['id' => $this->gula->id]);
    }

    public function test_bahan_yang_dipakai_di_komposisi_bahan_lain_tetap_tidak_bisa_dihapus(): void
    {
        $this->semiDenganKomposisi('Boba - Modif 1');

        $this->actingAs($this->admin)
            ->delete(route('master.ingredients.destroy', $this->boba))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('ingredients', ['id' => $this->boba->id]);
    }

    public function test_bahan_setengah_jadi_yang_pernah_diproduksi_tidak_bisa_dihapus(): void
    {
        $semi  = $this->semiDenganKomposisi('Boba - Modif 2');
        $store = Store::forceCreate(['store_code' => '1', 'name' => 'Toko A', 'area' => 'Area 1']);
        ProductionLog::forceCreate([
            'store_id' => $store->id, 'semi_finished_id' => $semi->id, 'qty_produced' => 1000,
            'production_date' => '2026-11-01', 'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->delete(route('master.ingredients.destroy', $semi))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('ingredients', ['id' => $semi->id]);
        $this->assertDatabaseHas('ingredient_compositions', ['parent_id' => $semi->id]);
    }
}
