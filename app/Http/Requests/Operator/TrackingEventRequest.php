<?php

namespace App\Http\Requests\Operator;

use App\Enums\CustomsChannel;
use App\Enums\ImportStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Evento de seguimiento (cambio de estado de la carga). Reglas del negocio que valida el servidor:
 * - la carga solo avanza: el nuevo estado debe ser posterior al actual;
 * - la fecha no puede ser futura ni anterior al último evento registrado;
 * - si la carga entra en aforo, hay que indicar el canal que asignó la aduana.
 */
class TrackingEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOperator() && $this->route('import')->isOperatedBy($this->user());
    }

    public function rules(): array
    {
        $import = $this->route('import');

        $allowed = array_map(fn (ImportStatus $status) => $status->value, $import->status->following());
        $lastEvent = $this->lastEventDate();

        return [
            'status' => ['required', Rule::in($allowed)],
            'event_date' => array_filter([
                'required',
                'date',
                'before_or_equal:now',
                $lastEvent ? 'after_or_equal:'.$lastEvent : null,
            ]),
            'location' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:300'],
            'customs_channel' => ['nullable', 'required_if:status,'.ImportStatus::EnAforo->value, Rule::enum(CustomsChannel::class)],
        ];
    }

    /**
     * Fecha del último evento de la importación.
     * reorder() quita el orden que trae la relación events(): PostgreSQL no acepta ORDER BY junto a MAX().
     */
    private function lastEventDate(): ?string
    {
        return $this->route('import')->events()->reorder()->max('event_date');
    }

    public function messages(): array
    {
        $lastEvent = $this->lastEventDate();

        return [
            'status.in' => 'Elige un estado posterior al actual: la carga no puede retroceder.',
            'event_date.before_or_equal' => 'La fecha del evento no puede ser futura.',
            'event_date.after_or_equal' => 'La fecha no puede ser anterior al último evento ('
                .($lastEvent ? Carbon::parse($lastEvent)->format('d/m/Y H:i') : '').').',
            'customs_channel.required_if' => 'Indica el canal de aforo que asignó la aduana.',
        ];
    }

    public function attributes(): array
    {
        return [
            'status' => 'nuevo estado',
            'event_date' => 'fecha y hora',
            'location' => 'lugar',
            'note' => 'nota',
            'customs_channel' => 'canal de aforo',
        ];
    }
}
