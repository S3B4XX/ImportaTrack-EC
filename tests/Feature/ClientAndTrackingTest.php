<?php

namespace Tests\Feature;

use App\Models\Import;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Panel del Cliente (solo sus importaciones) y rastreo público (sin montos ni datos privados). */
class ClientAndTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-14 12:00'));
    }

    private function andina(): User
    {
        return User::where('email', 'compras@importadoraandina.ec')->firstOrFail();
    }

    public function test_el_cliente_solo_ve_sus_importaciones(): void
    {
        $this->actingAs($this->andina())->get('/')->assertRedirect(route('client.imports.index'));

        $this->get(route('client.imports.index'))
            ->assertOk()
            ->assertSee(['IMP-2026-0001', 'IMP-2026-0003', 'IMP-2026-0004'])
            ->assertDontSee('IMP-2026-0002')       // es de TecnoParts
            ->assertSee('$13.649,78');
    }

    public function test_el_cliente_ve_el_detalle_propio_pero_no_el_ajeno(): void
    {
        $this->actingAs($this->andina());

        $this->get(route('client.imports.show', Import::where('code', 'IMP-2026-0001')->first()))
            ->assertOk()
            ->assertSee('Liquidación de importación')
            ->assertSee('Retraso leve');

        $this->get(route('client.imports.show', Import::where('code', 'IMP-2026-0002')->first()))
            ->assertForbidden();
    }

    public function test_el_rastreo_publico_no_pide_sesion_ni_muestra_datos_privados(): void
    {
        $this->get(route('tracking.index'))->assertOk()->assertSee('Rastreo de carga');

        $this->get(route('tracking.show', ['codigo' => ' imp-2026-0001 ']))   // minúsculas y espacios
            ->assertOk()
            ->assertSee(['IMP-2026-0001', 'Liberada', 'Puerto de Guayaquil', 'Retraso leve'])
            ->assertDontSee('$')                              // ningún monto
            ->assertDontSee('Importadora Andina')             // ni el cliente
            ->assertDontSee('1792345677001')                  // ni su RUC
            ->assertDontSee('Contenedor 20 pies embarcado.'); // ni las notas internas
    }

    public function test_el_rastreo_valida_el_codigo_en_el_servidor(): void
    {
        $this->get(route('tracking.show', ['codigo' => 'ABC']))
            ->assertRedirect(route('tracking.index'))
            ->assertSessionHasErrors(['codigo' => 'El código tiene la forma IMP-2026-0001.']);

        $this->get(route('tracking.show', ['codigo' => 'IMP-2026-9999']))
            ->assertSessionHasErrors(['codigo' => 'No encontramos una importación con ese código.']);
    }

    public function test_el_rastreo_muestra_la_alerta_temprana(): void
    {
        // IMP-2026-0005: aérea, debía liberarse el 12/12 y sigue en aforo el 14/12.
        $this->get(route('tracking.show', ['codigo' => 'IMP-2026-0005']))
            ->assertOk()
            ->assertSee('Plazo vencido:')
            ->assertSee('Pronóstico: Retraso crítico');
    }
}
