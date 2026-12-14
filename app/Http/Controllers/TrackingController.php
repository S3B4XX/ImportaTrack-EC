<?php

namespace App\Http\Controllers;

use App\Enums\ImportStatus;
use App\Http\Requests\TrackingSearchRequest;
use App\Models\Import;
use Illuminate\View\View;

/**
 * Rastreo público: cualquier persona con el código ve dónde está la carga, sin iniciar sesión.
 * Solo se muestran el estado, las fechas y los lugares: nunca montos ni datos del cliente.
 */
class TrackingController extends Controller
{
    public function index(): View
    {
        return view('tracking.index', ['import' => null, 'steps' => ImportStatus::cases()]);
    }

    public function show(TrackingSearchRequest $request): View
    {
        $import = Import::with(['supplier', 'events'])
            ->where('code', $request->validated('codigo'))
            ->firstOrFail();

        return view('tracking.index', [
            'import' => $import,
            'steps' => ImportStatus::cases(),
            'forecast' => $import->forecast(Import::historicalDeviationByMode()),
        ]);
    }
}
