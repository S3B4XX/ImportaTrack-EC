<?php

namespace Tests\Feature;

use App\Enums\Compliance;
use App\Enums\ImportStatus;
use App\Models\Import;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\TariffItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Panel del Operador: tablero, registro de importaciones, productos y eventos de seguimiento. */
class OperatorImportTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Fecha fija: las reglas de fechas y la alerta temprana dependen de "hoy".
        $this->travelTo(Carbon::parse('2026-12-14 12:00'));
    }

    private function operator(): User
    {
        return User::where('email', 'operador@importatrack.ec')->firstOrFail();
    }

    private function import(string $code): Import
    {
        return Import::where('code', $code)->firstOrFail();
    }

    private function newImportData(array $overrides = []): array
    {
        return array_merge([
            'client_id' => User::where('email', 'logistica@tecnoparts.ec')->value('id'),
            'supplier_id' => Supplier::where('name', 'Miami IT Supply')->value('id'),
            'transport_mode' => 'AEREO',
            'incoterm' => 'FCA',
            'freight' => '300,50',
            'insurance' => '40',
            'local_costs' => '',
            'estimated_release_at' => '2026-12-28',
        ], $overrides);
    }

    private function productData(string $tariffCode, array $overrides = []): array
    {
        $item = TariffItem::with('chapter')->where('code', $tariffCode)->firstOrFail();

        return array_merge([
            'tariff_section_id' => $item->chapter->tariff_section_id,
            'tariff_chapter_id' => $item->tariff_chapter_id,
            'tariff_item_id' => $item->id,
            'description' => 'Switches de 24 puertos',
            'quantity' => '5',
            'unit_fob' => '450,00',
        ], $overrides);
    }

    public function test_el_inicio_lleva_al_tablero_por_etapas(): void
    {
        $this->actingAs($this->operator())->get('/')->assertRedirect(route('operator.imports.index'));

        $this->get(route('operator.imports.index'))
            ->assertOk()
            ->assertSeeInOrder(['Por embarcar', 'En camino', 'En aduana', 'Cerradas'])
            ->assertSee('IMP-2026-0005')
            ->assertSee('Pronóstico:');
    }

    public function test_registra_una_importacion_con_codigo_correlativo_y_su_primer_evento(): void
    {
        $response = $this->actingAs($this->operator())->post(route('operator.imports.store'), $this->newImportData());

        $import = $this->import('IMP-2026-0007');   // el seeder llega hasta la 0006
        $response->assertRedirect(route('operator.imports.show', $import));

        $this->assertSame(ImportStatus::Registrada, $import->status);
        $this->assertSame('300.50', $import->freight);                // aceptó la coma decimal
        $this->assertSame('0.00', $import->local_costs);
        $this->assertTrue($import->isOperatedBy($this->operator()));
        $this->assertSame(1, $import->events()->count());
    }

    public function test_se_puede_registrar_un_evento_en_el_mismo_minuto_del_alta(): void
    {
        // El formulario envía la hora sin segundos (12:00); el alta ocurrió a las 12:00:35.
        $this->travelTo(Carbon::parse('2026-12-14 12:00:35'));
        $this->actingAs($this->operator())->post(route('operator.imports.store'), $this->newImportData());
        $import = $this->import('IMP-2026-0007');

        $this->post(route('operator.imports.events.store', $import), [
            'status' => 'EMBARCADA', 'event_date' => '2026-12-14T12:00', 'location' => 'Aeropuerto de Miami',
        ])->assertSessionHasNoErrors();

        $this->assertSame(ImportStatus::Embarcada, $import->refresh()->status);
    }

    public function test_el_cliente_debe_tener_rol_cliente_y_la_fecha_estimada_no_puede_ser_pasada(): void
    {
        $this->actingAs($this->operator())
            ->post(route('operator.imports.store'), $this->newImportData([
                'client_id' => $this->operator()->id,
                'estimated_release_at' => '2026-12-01',
                'incoterm' => 'XYZ',
            ]))
            ->assertSessionHasErrors([
                'client_id' => 'El cliente seleccionado no existe o no tiene el rol Cliente.',
                'estimated_release_at' => 'La liberación estimada no puede ser una fecha pasada.',
                'incoterm',
            ]);

        $this->assertSame(6, Import::count());
    }

    public function test_agrega_un_producto_y_valida_la_cascada(): void
    {
        $import = $this->import('IMP-2026-0006');
        $this->actingAs($this->operator());

        $this->post(route('operator.imports.items.store', $import), $this->productData('8517620000'))
            ->assertRedirect(route('operator.imports.show', $import));
        $this->assertSame(3, $import->items()->count());

        // Partida del capítulo 85 con el capítulo 84 elegido: la cascada no cuadra.
        $wrong = $this->productData('8517620000', [
            'tariff_chapter_id' => TariffItem::with('chapter')->where('code', '8471500000')->first()->tariff_chapter_id,
        ]);
        $this->post(route('operator.imports.items.store', $import), $wrong)
            ->assertSessionHasErrors(['tariff_item_id' => 'La partida seleccionada no pertenece al capítulo elegido.']);
    }

    public function test_los_eventos_solo_avanzan_y_la_liberacion_calcula_el_semaforo(): void
    {
        $import = $this->import('IMP-2026-0005');   // En aforo
        $this->actingAs($this->operator());

        $this->post(route('operator.imports.events.store', $import), [
            'status' => 'EMBARCADA', 'event_date' => '2026-12-14T10:00', 'location' => 'Quito',
        ])->assertSessionHasErrors(['status' => 'Elige un estado posterior al actual: la carga no puede retroceder.']);

        $this->post(route('operator.imports.events.store', $import), [
            'status' => 'LIBERADA', 'event_date' => '2026-12-14T09:30', 'location' => 'SENAE Quito',
        ])->assertRedirect(route('operator.imports.show', $import));

        $import->refresh();
        $this->assertSame(ImportStatus::Liberada, $import->status);
        $this->assertSame('2026-12-14', $import->released_at->toDateString());
        // Estimada en 7 días (05/12 → 12/12), liberada en 9: desviación 28,6% → Retraso crítico.
        $this->assertSame(Compliance::RetrasoCritico, $import->getCompliance());
    }

    public function test_reglas_de_fecha_y_canal_de_aforo(): void
    {
        $import = $this->import('IMP-2026-0006');   // Registrada el 11/12
        $this->actingAs($this->operator());

        $this->post(route('operator.imports.events.store', $import), [
            'status' => 'EN_AFORO', 'event_date' => '2026-12-10T08:00', 'location' => 'SENAE',
        ])->assertSessionHasErrors(['event_date', 'customs_channel' => 'Indica el canal de aforo que asignó la aduana.']);

        $this->post(route('operator.imports.events.store', $import), [
            'status' => 'EMBARCADA', 'event_date' => '2026-12-20T08:00', 'location' => 'Colón',
        ])->assertSessionHasErrors(['event_date' => 'La fecha del evento no puede ser futura.']);

        // Embarcada: se llena la fecha de embarque y desde ahí corre el pronóstico.
        $this->post(route('operator.imports.events.store', $import), [
            'status' => 'EMBARCADA', 'event_date' => '2026-12-13T08:00', 'location' => 'Puerto de Colón',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-13', $import->refresh()->shipped_at->toDateString());
    }

    public function test_una_importacion_liberada_ya_no_cambia(): void
    {
        $import = $this->import('IMP-2026-0001');
        $this->actingAs($this->operator());

        $this->get(route('operator.imports.edit', $import))->assertForbidden();
        $this->put(route('operator.imports.update', $import), $this->newImportData())->assertForbidden();
        $this->post(route('operator.imports.items.store', $import), $this->productData('8471500000'))->assertForbidden();
    }

    public function test_la_fecha_estimada_queda_fija_despues_del_embarque(): void
    {
        $import = $this->import('IMP-2026-0005');   // embarcada el 05/12, estimada para el 12/12

        $this->actingAs($this->operator())
            ->put(route('operator.imports.update', $import), $this->newImportData([
                'client_id' => $import->client_id,
                'estimated_release_at' => '2027-01-31',
            ]))
            ->assertRedirect(route('operator.imports.show', $import));

        $this->assertSame('2026-12-12', $import->refresh()->estimated_release_at->toDateString());
    }

    public function test_otro_operador_no_ve_ni_mueve_importaciones_ajenas(): void
    {
        $other = User::create([
            'role_id' => Role::idFor(Role::OPERATOR), 'email' => 'otro@importatrack.ec',
            'first_name' => 'Otro', 'last_name' => 'Operador', 'password' => 'secreto123',
        ]);
        $import = $this->import('IMP-2026-0003');

        $this->actingAs($other)->get(route('operator.imports.show', $import))->assertForbidden();
        $this->actingAs($other)->post(route('operator.imports.events.store', $import), [
            'status' => 'ARRIBO', 'event_date' => '2026-12-14T08:00', 'location' => 'Guayaquil',
        ])->assertForbidden();
        $this->actingAs($other)->get(route('operator.imports.index'))->assertOk()->assertDontSee('IMP-2026-0003');
    }

    public function test_solo_se_elimina_una_importacion_recien_registrada(): void
    {
        $this->actingAs($this->operator());

        $this->delete(route('operator.imports.destroy', $this->import('IMP-2026-0005')))->assertSessionHas('error');
        $this->assertSame(6, Import::count());

        $this->delete(route('operator.imports.destroy', $this->import('IMP-2026-0006')))
            ->assertRedirect(route('operator.imports.index'));
        $this->assertNull(Import::where('code', 'IMP-2026-0006')->first());
    }

    public function test_no_se_borra_un_producto_de_otra_importacion(): void
    {
        $foreignItem = $this->import('IMP-2026-0001')->items()->first();

        // scopeBindings: el producto no es de IMP-2026-0006 → 404, aunque el id exista.
        $this->actingAs($this->operator())
            ->delete(route('operator.imports.items.destroy', [$this->import('IMP-2026-0006'), $foreignItem]))
            ->assertNotFound();
    }

    public function test_el_cliente_y_el_admin_no_entran_al_panel_del_operador(): void
    {
        foreach ([Role::CLIENT, Role::ADMIN] as $role) {
            $user = User::whereRelation('role', 'code', $role)->first();
            $this->actingAs($user)->get(route('operator.imports.index'))->assertForbidden();
        }
    }
}
