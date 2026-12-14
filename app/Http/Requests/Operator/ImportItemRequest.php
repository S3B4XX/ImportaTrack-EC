<?php

namespace App\Http\Requests\Operator;

use App\Http\Requests\Concerns\AcceptsDecimalComma;
use App\Http\Requests\Concerns\ValidatesTariffCascade;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Producto de una importación. La partida (de la que sale el % Ad Valorem) se elige con la
 * cascada Sección → Capítulo → Partida y el servidor comprueba que cada nivel cuadre.
 */
class ImportItemRequest extends FormRequest
{
    use AcceptsDecimalComma, ValidatesTariffCascade;

    public function authorize(): bool
    {
        $import = $this->route('import');

        // Solo el operador de la importación, y solo mientras su liquidación no esté cerrada.
        return $this->user()?->isOperator()
            && $import->isOperatedBy($this->user())
            && $import->acceptsChanges();
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeDecimals(['unit_fob']);
    }

    public function rules(): array
    {
        return [
            ...$this->tariffCascadeRules(),
            'description' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'unit_fob' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999.99'],
        ];
    }

    public function messages(): array
    {
        return [
            ...$this->tariffCascadeMessages(),
            'unit_fob.min' => 'El valor FOB unitario debe ser mayor que cero.',
        ];
    }

    public function attributes(): array
    {
        return [
            ...$this->tariffCascadeAttributes(),
            'description' => 'descripción',
            'quantity' => 'cantidad',
            'unit_fob' => 'valor FOB unitario',
        ];
    }
}
