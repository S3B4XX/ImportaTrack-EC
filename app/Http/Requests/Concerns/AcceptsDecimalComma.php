<?php

namespace App\Http\Requests\Concerns;

/**
 * En Ecuador los montos se escriben con coma decimal ("1500,50").
 * Antes de validar, la coma se cambia por punto para que la regla 'numeric' los acepte.
 * Solo se toca si llegó texto; un arreglo (campo[]=...) lo sigue rechazando 'numeric'.
 */
trait AcceptsDecimalComma
{
    /** @param  array<int, string>  $fields */
    protected function normalizeDecimals(array $fields): void
    {
        foreach ($fields as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => str_replace(',', '.', trim($value))]);
            }
        }
    }
}
