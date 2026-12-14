<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;

/**
 * Reglas de la cascada Sección → Capítulo → Partida, compartidas por el simulador
 * y el formulario de productos. El servidor comprueba que cada nivel pertenezca al anterior,
 * aunque el JavaScript ya solo muestre las opciones correctas: una petición manipulada no pasa.
 */
trait ValidatesTariffCascade
{
    protected function tariffCascadeRules(): array
    {
        return [
            'tariff_section_id' => ['required', 'integer', Rule::exists('tariff_sections', 'id')],
            'tariff_chapter_id' => [
                'required',
                'integer',
                Rule::exists('tariff_chapters', 'id')->where('tariff_section_id', $this->integer('tariff_section_id')),
            ],
            'tariff_item_id' => [
                'required',
                'integer',
                Rule::exists('tariff_items', 'id')->where('tariff_chapter_id', $this->integer('tariff_chapter_id')),
            ],
        ];
    }

    protected function tariffCascadeMessages(): array
    {
        return [
            'tariff_chapter_id.exists' => 'El capítulo seleccionado no pertenece a la sección elegida.',
            'tariff_item_id.exists' => 'La partida seleccionada no pertenece al capítulo elegido.',
        ];
    }

    protected function tariffCascadeAttributes(): array
    {
        return [
            'tariff_section_id' => 'sección',
            'tariff_chapter_id' => 'capítulo',
            'tariff_item_id' => 'partida',
        ];
    }
}
