<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\TrackingEventRequest;
use App\Models\Import;
use Illuminate\Http\RedirectResponse;

/** Eventos de seguimiento: cada uno mueve la carga a un nuevo estado. */
class TrackingEventController extends Controller
{
    public function store(TrackingEventRequest $request, Import $import): RedirectResponse
    {
        // El modelo guarda el evento y actualiza estado y fechas en una sola transacción.
        $event = $import->registerEvent($request->validated(), $request->user());

        return redirect()->route('operator.imports.show', $import)
            ->with('success', "{$import->code} pasó a «{$event->status->label()}».");
    }
}
