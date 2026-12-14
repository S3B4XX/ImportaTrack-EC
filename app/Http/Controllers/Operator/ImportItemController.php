<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\ImportItemRequest;
use App\Models\Import;
use App\Models\ImportItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Productos de una importación. Cada uno trae su partida, de la que sale su % Ad Valorem. */
class ImportItemController extends Controller
{
    public function store(ImportItemRequest $request, Import $import): RedirectResponse
    {
        // La sección y el capítulo solo sirven para elegir la partida: no se guardan.
        $item = $import->items()->create($request->safe()->except(['tariff_section_id', 'tariff_chapter_id']));

        return redirect()->route('operator.imports.show', $import)
            ->with('success', "Producto \"{$item->description}\" agregado. La liquidación ya lo incluye.");
    }

    /** La ruta usa scopeBindings: el producto debe pertenecer a esta importación (si no, 404). */
    public function destroy(Request $request, Import $import, ImportItem $item): RedirectResponse
    {
        abort_unless($import->isOperatedBy($request->user()), 403, 'Esta importación la gestiona otro operador.');

        if (! $import->acceptsChanges()) {
            return back()->with('error', 'La importación ya fue liberada: su liquidación está cerrada.');
        }

        $item->delete();

        return redirect()->route('operator.imports.show', $import)
            ->with('success', "Producto \"{$item->description}\" eliminado.");
    }
}
