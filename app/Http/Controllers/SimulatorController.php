<?php

namespace App\Http\Controllers;

use App\Http\Requests\SimulationRequest;
use App\Models\Import;
use App\Models\TariffItem;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Simulador de importación: "¿cuánto me costaría traer este producto?".
 * Calcula con los mismos métodos del modelo Import que la liquidación real, pero no guarda nada.
 */
class SimulatorController extends Controller
{
    /** Formulario vacío (o con los datos y errores de un intento anterior). */
    public function create(Request $request): View
    {
        return view('simulator.index', $this->formData($request) + ['result' => null]);
    }

    /**
     * Calcula la liquidación simulada.
     * - Con JavaScript, fetch pide el cálculo mientras el usuario escribe y aquí se responde
     *   solo el bloque de resultado (HTML ya armado): el JavaScript solo lo pega en la página.
     * - Sin JavaScript, el botón Calcular trae la página completa con el mismo bloque.
     * Una sola vista de resultado para los dos casos: las cifras se formatean en un solo lugar.
     */
    public function calculate(SimulationRequest $request): View
    {
        $data = $request->validated();

        $import = Import::simulation(
            tariffItem: TariffItem::findOrFail($data['tariff_item_id']),
            quantity: (int) $data['quantity'],
            unitFob: (float) $data['unit_fob'],
            freight: (float) $data['freight'],
            insurance: (float) $data['insurance'],
            localCosts: (float) ($data['local_costs'] ?? 0),
        );

        $liquidation = $import->liquidation();

        $result = [
            'row' => $liquidation['items'][0],          // el único producto simulado
            'totals' => $liquidation['totals'],
            'rates' => $liquidation['rates'],
            'breakdown' => $import->costBreakdown($liquidation),
        ];

        if ($request->ajax()) {
            return view('simulator._result', $result);
        }

        return view('simulator.index', $this->formData($request) + ['result' => $result]);
    }

    /** Listas de los dropdowns en cascada, con lo que ya se haya elegido (o lo que volvió con error). */
    private function formData(Request $request): array
    {
        return TariffItem::cascadeOptions(
            (int) $request->old('tariff_section_id', $request->input('tariff_section_id')),
            (int) $request->old('tariff_chapter_id', $request->input('tariff_chapter_id')),
        );
    }
}
