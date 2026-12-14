<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AcceptsDecimalComma;
use App\Http\Requests\Concerns\ValidatesTariffCascade;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos del simulador de importación.
 *
 * Se valida en el servidor aunque el cálculo se pida "en vivo" con JavaScript:
 * fetch envía los mismos campos que el botón Calcular y pasan por estas mismas reglas.
 * La partida llega de un dropdown en cascada (Sección → Capítulo → Partida) y aquí
 * se comprueba que cada nivel pertenezca al anterior.
 */
class SimulationRequest extends FormRequest
{
    use AcceptsDecimalComma, ValidatesTariffCascade;

    /** Sin JavaScript, si algo falla se vuelve al formulario con los errores junto a cada campo. */
    protected $redirectRoute = 'simulator.create';

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isClient() || $user->isOperator());
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeDecimals(['unit_fob', 'freight', 'insurance', 'local_costs']);
    }

    public function rules(): array
    {
        return [
            ...$this->tariffCascadeRules(),
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'unit_fob' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999.99'],
            'freight' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'insurance' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'local_costs' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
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
            'quantity' => 'cantidad',
            'unit_fob' => 'valor FOB unitario',
            'freight' => 'flete',
            'insurance' => 'seguro',
            'local_costs' => 'gastos locales',
        ];
    }
}
