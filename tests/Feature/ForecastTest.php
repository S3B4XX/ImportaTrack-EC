<?php

namespace Tests\Feature;

use App\Enums\Compliance;
use App\Enums\ImportStatus;
use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Alerta temprana: anticipa el semáforo con el historial de cada tipo de transporte. */
class ForecastTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function import(string $code): Import
    {
        return Import::where('code', $code)->firstOrFail();
    }

    public function test_el_historial_promedia_la_desviacion_por_transporte(): void
    {
        $history = Import::historicalDeviationByMode();

        // Marítimo: IMP-0001 (+13,3%) e IMP-0004 (+5,7%) → 9,5%. Aéreo: IMP-0002 (−14,3%).
        $this->assertEqualsWithDelta(0.0952, $history['MARITIMO'], 0.0001);
        $this->assertEqualsWithDelta(-0.1429, $history['AEREO'], 0.0001);
        $this->assertArrayNotHasKey('TERRESTRE', $history);
    }

    public function test_pronostica_un_retraso_leve_antes_de_que_ocurra(): void
    {
        // 25/10: IMP-0003 (marítima) va en camino y aún está dentro del plazo (estimada al 30/11).
        $this->travelTo(Carbon::parse('2026-10-25'));

        $forecast = $this->import('IMP-2026-0003')->forecast(Import::historicalDeviationByMode());

        // 41 días estimados × 1,095 ≈ 45 días → se espera el 04/12, 4 días tarde (9,8%).
        $this->assertSame('2026-12-04', $forecast['date']->toDateString());
        $this->assertSame(4, $forecast['days_late']);
        $this->assertSame(Compliance::RetrasoLeve, $forecast['compliance']);
        $this->assertFalse($forecast['overdue']);
    }

    public function test_si_el_plazo_ya_vencio_la_fecha_esperada_es_hoy(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14'));

        // IMP-0005 (aérea): estimada al 12/12, sigue sin liberarse el 14/12.
        $forecast = $this->import('IMP-2026-0005')->forecast(Import::historicalDeviationByMode());

        $this->assertSame('2026-12-14', $forecast['date']->toDateString());
        $this->assertSame(2, $forecast['days_late']);
        $this->assertSame(Compliance::RetrasoCritico, $forecast['compliance']);   // 2 de 7 días = 28,6%
        $this->assertTrue($forecast['overdue']);
    }

    public function test_no_hay_pronostico_sin_embarque_ni_despues_de_liberar(): void
    {
        $history = Import::historicalDeviationByMode();

        $this->assertNull($this->import('IMP-2026-0006')->forecast($history));   // Registrada
        $this->assertNull($this->import('IMP-2026-0001')->forecast($history));   // Liberada
    }

    public function test_los_estados_solo_avanzan(): void
    {
        $this->assertSame([ImportStatus::Liberada, ImportStatus::Entregada], ImportStatus::EnAforo->following());
        $this->assertSame([], ImportStatus::Entregada->following());
        $this->assertTrue(ImportStatus::EnAforo->reached(ImportStatus::Embarcada));
        $this->assertFalse(ImportStatus::Registrada->reached(ImportStatus::Embarcada));
    }
}
