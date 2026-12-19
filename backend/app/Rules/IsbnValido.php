<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IsbnValido implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $limpio = trim($value);
        if ($limpio === '') {
            return;
        }

        if (preg_match('/^[0-9Xx\-\s]+$/', $limpio) !== 1) {
            $fail('El ISBN solo puede contener dígitos, guiones, espacios y X al final en ISBN-10.');

            return;
        }

        $compacto = strtoupper((string) preg_replace('/[\-\s]+/', '', $limpio));

        $esIsbn10 = preg_match('/^[0-9]{9}[0-9X]$/', $compacto) === 1;
        $esIsbn13 = preg_match('/^(978|979)[0-9]{10}$/', $compacto) === 1;

        if (! $esIsbn10 && ! $esIsbn13) {
            $fail('El ISBN debe tener un formato válido de ISBN-10 o ISBN-13 (10 o 13 dígitos; ej. 978-99954-18-21-2).');
        }
    }
}
