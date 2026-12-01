<?php

namespace App\Rules;

use App\Support\Cpf;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * S-45: CPF validado pelos dígitos verificadores.
 */
class CpfValido implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! Cpf::valido(is_scalar($value) ? (string) $value : null)) {
            $fail('O CPF informado não é válido.');
        }
    }
}
