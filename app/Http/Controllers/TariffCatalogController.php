<?php

namespace App\Http\Controllers;

use App\Models\TariffChapter;
use App\Models\TariffItem;
use App\Models\TariffSection;
use Illuminate\Http\JsonResponse;

/**
 * Arancel de solo lectura para los dropdowns en cascada de los usuarios que no administran
 * catálogos (Cliente y Operador): solo lo que tiene partidas cargadas, para no ofrecer
 * capítulos vacíos. La administración mantiene su propia ruta en /admin, con el arancel completo.
 * Las dos respuestas tienen la misma forma (id, code, name) para que app.js las pinte igual.
 */
class TariffCatalogController extends Controller
{
    /** Capítulos de una sección que tienen partidas cargadas: Sección → Capítulo. */
    public function chapters(TariffSection $section): JsonResponse
    {
        return response()->json($section->chapters()->whereHas('items')->get(['id', 'code', 'name']));
    }

    /** Partidas de un capítulo, con su Ad Valorem a la vista: Capítulo → Partida. */
    public function items(TariffChapter $chapter): JsonResponse
    {
        $items = $chapter->items()->orderBy('code')->get()->map(fn (TariffItem $item) => [
            'id' => $item->id,
            'code' => $item->formatted_code,
            'name' => $item->option_name,
        ]);

        return response()->json($items);
    }
}
