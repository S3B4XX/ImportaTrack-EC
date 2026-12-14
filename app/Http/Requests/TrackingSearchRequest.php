<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Código que escribe el visitante en el rastreo público. */
class TrackingSearchRequest extends FormRequest
{
    /** Sin JavaScript, si el código no es válido se vuelve al formulario con el error. */
    protected $redirectRoute = 'tracking.index';

    /** El rastreo es público: no hace falta iniciar sesión. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // " imp-2026-0001 " → "IMP-2026-0001": se acepta en minúsculas y con espacios.
        $code = $this->input('codigo');

        $this->merge(['codigo' => is_string($code) ? mb_strtoupper(trim($code)) : $code]);
    }

    public function rules(): array
    {
        return [
            'codigo' => [
                'bail',
                'required',
                'string',
                'regex:/^IMP-\d{4}-\d{4}$/',
                Rule::exists('imports', 'code'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'codigo.regex' => 'El código tiene la forma IMP-2026-0001.',
            'codigo.exists' => 'No encontramos una importación con ese código.',
        ];
    }

    public function attributes(): array
    {
        return ['codigo' => 'código de importación'];
    }
}
