<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Import;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** El Cliente (importador) consulta solo sus importaciones: estado, liquidación y pronóstico. */
class ImportController extends Controller
{
    public function index(Request $request): View
    {
        $imports = $request->user()->clientImports()
            ->with(['supplier', 'items.tariffItem'])
            ->latest('created_at')
            ->get();

        $history = Import::historicalDeviationByMode();

        // Los cálculos se hacen aquí y no en la vista: la vista solo muestra.
        return view('client.imports.index', [
            'imports' => $imports,
            'costs' => $imports->mapWithKeys(fn (Import $import) => [$import->id => $import->calculateLandedCost()]),
            'forecasts' => $imports->mapWithKeys(fn (Import $import) => [$import->id => $import->forecast($history)]),
        ]);
    }

    public function show(Request $request, Import $import): View
    {
        // Un cliente no puede ver la importación de otro aunque cambie el número en la URL.
        abort_unless($import->belongsToClient($request->user()), 403, 'Esta importación no es tuya.');

        $import->load(['client', 'operator', 'supplier', 'items.tariffItem', 'events.user']);

        return view('client.imports.show', ['import' => $import] + $import->report());
    }
}
