<?php

namespace App\Http\Requests\Operator;

use App\Enums\ImportStatus;
use App\Enums\TransportMode;
use App\Http\Requests\Concerns\AcceptsDecimalComma;
use App\Models\Import;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos generales de una importación (crear y editar).
 * Cliente, proveedor, transporte e incoterm llegan de dropdowns; aquí se comprueba que existan
 * y que el "cliente" elegido sea de verdad un usuario con rol Cliente.
 */
class ImportRequest extends FormRequest
{
    use AcceptsDecimalComma;

    public function authorize(): bool
    {
        $user = $this->user();
        $import = $this->route('import');   // null al crear

        if (! $user?->isOperator()) {
            return false;
        }

        // Al editar: solo su propia importación y solo mientras su liquidación no esté cerrada.
        return ! $import instanceof Import || ($import->isOperatedBy($user) && $import->acceptsChanges());
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeDecimals(['freight', 'insurance', 'local_costs']);

        // Gastos locales es opcional: vacío vale 0, porque la columna no acepta NULL.
        if (blank($this->input('local_costs'))) {
            $this->merge(['local_costs' => '0']);
        }
    }

    public function rules(): array
    {
        return [
            'client_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where('role_id', Role::idFor(Role::CLIENT)),
            ],
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'transport_mode' => ['required', Rule::enum(TransportMode::class)],
            'incoterm' => ['required', 'string', Rule::in(config('catalogs.incoterms'))],
            'freight' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'insurance' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'local_costs' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'estimated_release_at' => $this->estimatedDateRules(),
        ];
    }

    /**
     * La fecha estimada de liberación es el compromiso con el que se mide el cumplimiento.
     * Se fija al registrar la importación y ya no cambia después del embarque:
     * moverla entonces maquillaría el semáforo. 'exclude' la saca de los datos validados.
     */
    private function estimatedDateRules(): array
    {
        $import = $this->route('import');

        if ($import instanceof Import && $import->status !== ImportStatus::Registrada) {
            return ['exclude'];
        }

        return ['required', 'date', 'after_or_equal:today'];
    }

    public function messages(): array
    {
        return [
            'client_id.exists' => 'El cliente seleccionado no existe o no tiene el rol Cliente.',
            'estimated_release_at.after_or_equal' => 'La liberación estimada no puede ser una fecha pasada.',
        ];
    }

    public function attributes(): array
    {
        return [
            'client_id' => 'cliente',
            'supplier_id' => 'proveedor',
            'transport_mode' => 'transporte',
            'incoterm' => 'incoterm',
            'freight' => 'flete',
            'insurance' => 'seguro',
            'local_costs' => 'gastos locales',
            'estimated_release_at' => 'liberación estimada',
        ];
    }
}
