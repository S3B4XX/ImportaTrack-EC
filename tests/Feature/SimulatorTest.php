<?php

namespace Tests\Feature;

use App\Models\Import;
use App\Models\ImportItem;
use App\Models\Role;
use App\Models\TariffChapter;
use App\Models\TariffItem;
use App\Models\TariffSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Simulador de importación: mismo cálculo que la liquidación real, sin guardar nada. */
class SimulatorTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function user(string $roleCode): User
    {
        return User::whereRelation('role', 'code', $roleCode)->firstOrFail();
    }

    /**
     * Los servidores de IMP-2026-0001: 10 unidades a $800, con la parte del flete ($640),
     * del seguro ($80) y de los gastos locales ($240) que les toca en esa importación.
     */
    private function serverParams(array $overrides = []): array
    {
        $item = TariffItem::with('chapter')->where('code', '8471500000')->firstOrFail();

        return array_merge([
            'tariff_section_id' => $item->chapter->tariff_section_id,
            'tariff_chapter_id' => $item->tariff_chapter_id,
            'tariff_item_id' => $item->id,
            'quantity' => '10',
            'unit_fob' => '800',
            'freight' => '640',
            'insurance' => '80',
            'local_costs' => '240',
        ], $overrides);
    }

    /** Las mismas cabeceras que envía app.js (initSimulator) con fetch. */
    private function fetchHeaders(): array
    {
        return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
    }

    public function test_el_cliente_y_el_operador_ven_el_simulador(): void
    {
        foreach ([Role::CLIENT, Role::OPERATOR] as $role) {
            $this->actingAs($this->user($role))
                ->get(route('simulator.create'))
                ->assertOk()
                ->assertSee('Simulador de importación');
        }
    }

    public function test_el_administrador_y_los_visitantes_no_entran(): void
    {
        $this->actingAs($this->user(Role::ADMIN))->get(route('simulator.create'))->assertForbidden();

        auth()->logout();
        $this->get(route('simulator.create'))->assertRedirect(route('login'));
    }

    public function test_el_simulador_da_lo_mismo_que_la_liquidacion_real(): void
    {
        // En la liquidación de IMP-2026-0001 los servidores cuestan $1.081,95 por unidad.
        $real = Import::where('code', 'IMP-2026-0001')->firstOrFail()->liquidation()['items'][0];

        $response = $this->actingAs($this->user(Role::CLIENT))
            ->get(route('simulator.calculate', $this->serverParams()))
            ->assertOk()
            ->assertSee('$10.819,54')    // costo total puesto en bodega
            ->assertSee('$1.081,95');    // costo por unidad

        $result = $response->viewData('result');
        $this->assertSame($real['unit_cost'], $result['row']['unit_cost']);
        $this->assertSame($real['iva'], $result['row']['iva']);
        $this->assertSame(10819.54, $result['totals']['total']);
    }

    public function test_acepta_la_coma_decimal(): void
    {
        $this->actingAs($this->user(Role::CLIENT))
            ->get(route('simulator.calculate', $this->serverParams(['unit_fob' => '800,00', 'freight' => '640,0'])))
            ->assertOk()
            ->assertSee('$10.819,54');
    }

    public function test_la_composicion_suma_el_total_y_el_cien_por_ciento(): void
    {
        $import = Import::simulation(
            tariffItem: TariffItem::where('code', '8471500000')->firstOrFail(),
            quantity: 10, unitFob: 800, freight: 640, insurance: 80, localCosts: 240,
        );
        $liquidation = $import->liquidation();
        $breakdown = $import->costBreakdown($liquidation);

        $this->assertEqualsWithDelta($liquidation['totals']['total'], array_sum(array_column($breakdown, 'amount')), 0.001);
        $this->assertEqualsWithDelta(1.0, array_sum(array_column($breakdown, 'share')), 0.000001);
        $this->assertSame(720.00, $breakdown['freight_insurance']['amount']);   // 640 + 80
    }

    public function test_simular_no_guarda_nada(): void
    {
        $imports = Import::count();
        $items = ImportItem::count();

        $this->actingAs($this->user(Role::CLIENT))
            ->get(route('simulator.calculate', $this->serverParams()))
            ->assertOk();

        $this->assertSame($imports, Import::count());
        $this->assertSame($items, ImportItem::count());
    }

    public function test_rechaza_una_partida_que_no_es_del_capitulo_elegido(): void
    {
        // Los cables (capítulo 85) con el capítulo 84 elegido: la cascada no cuadra.
        $cable = TariffItem::where('code', '8544429000')->firstOrFail();

        $this->actingAs($this->user(Role::CLIENT))
            ->get(route('simulator.calculate', $this->serverParams(['tariff_item_id' => $cable->id])))
            ->assertRedirect(route('simulator.create'))
            ->assertSessionHasErrors(['tariff_item_id' => 'La partida seleccionada no pertenece al capítulo elegido.']);
    }

    public function test_rechaza_valores_negativos_texto_y_cantidad_cero(): void
    {
        $this->actingAs($this->user(Role::CLIENT))
            ->get(route('simulator.calculate', $this->serverParams([
                'quantity' => '0', 'unit_fob' => 'abc', 'freight' => '-5', 'insurance' => '10.555',
            ])))
            ->assertRedirect(route('simulator.create'))
            ->assertSessionHasErrors(['quantity', 'unit_fob', 'freight', 'insurance']);
    }

    public function test_con_fetch_responde_solo_el_bloque_de_resultado(): void
    {
        $this->actingAs($this->user(Role::CLIENT))
            ->get(route('simulator.calculate', $this->serverParams()), $this->fetchHeaders())
            ->assertOk()
            ->assertDontSee('<html', false)
            ->assertSee('data-summary', false)
            ->assertSee('$10.819,54');
    }

    public function test_con_fetch_los_errores_llegan_en_json(): void
    {
        $this->actingAs($this->user(Role::CLIENT))
            ->get(route('simulator.calculate', $this->serverParams(['unit_fob' => '0'])), $this->fetchHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['unit_fob' => 'El valor FOB unitario debe ser mayor que cero.']);
    }

    public function test_la_cascada_solo_ofrece_capitulos_con_partidas(): void
    {
        // La sección I tiene 5 capítulos, pero solo algunos tienen partidas cargadas.
        $section = TariffSection::where('code', 'I')->firstOrFail();

        $chapters = $this->actingAs($this->user(Role::CLIENT))
            ->getJson(route('tariff.chapters', $section))
            ->assertOk()
            ->json();

        $this->assertNotEmpty($chapters);
        $this->assertLessThan($section->chapters()->count(), count($chapters));
        foreach ($chapters as $chapter) {
            $this->assertTrue(TariffItem::where('tariff_chapter_id', $chapter['id'])->exists());
        }
    }

    public function test_una_seccion_sin_partidas_no_aparece_en_el_simulador_pero_si_al_administrador(): void
    {
        $empty = TariffSection::create(['code' => 'XXII', 'name' => 'Sección de prueba sin partidas']);
        TariffChapter::create(['tariff_section_id' => $empty->id, 'code' => '99', 'name' => 'Capítulo vacío de prueba']);

        $this->actingAs($this->user(Role::CLIENT))
            ->get(route('simulator.create'))
            ->assertOk()
            ->assertDontSee('Sección de prueba sin partidas');

        // El administrador carga partidas nuevas: en su formulario ve el arancel completo.
        $this->actingAs($this->user(Role::ADMIN))
            ->get(route('admin.tariff-items.create'))
            ->assertOk()
            ->assertSee('Sección de prueba sin partidas');
    }

    public function test_el_catalogo_del_arancel_alimenta_la_cascada_de_partidas(): void
    {
        $chapter = TariffItem::with('chapter')->where('code', '8471500000')->firstOrFail()->chapter;

        $this->actingAs($this->user(Role::CLIENT))
            ->getJson(route('tariff.items', $chapter))
            ->assertOk()
            ->assertJsonFragment(['code' => '8471.50.00.00']);

        auth()->logout();
        $this->getJson(route('tariff.items', $chapter))->assertUnauthorized();
    }
}
