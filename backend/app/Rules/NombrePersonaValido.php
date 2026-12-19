<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NombrePersonaValido implements ValidationRule
{
    public function __construct(
        private readonly bool $permitirMultiplesAutores = false,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $limpio = trim($value);
        if ($limpio === '') {
            return;
        }

        // Admite letras Unicode (incluye ñ, tildes, diéresis y diacríticos de lenguas
        // oficiales de Bolivia como quechua, aymara y guaraní), espacios, puntos, guiones y apóstrofe.
        $patron = $this->permitirMultiplesAutores
            ? '/^[\p{L}\p{M}\s.,\'’\-&;]+$/u'
            : '/^[\p{L}\p{M}\s.\'’\-]+$/u';

        if (preg_match($patron, $limpio) !== 1) {
            $mensaje = $this->permitirMultiplesAutores
                ? 'El campo :attribute solo puede contener letras, espacios y signos de autoría (., -, \', &, ;), sin números.'
                : 'El campo :attribute solo puede contener letras, espacios, puntos, guiones y apóstrofe, sin números.';
            $fail($mensaje);

            return;
        }

        if (preg_match_all('/\p{L}/u', $limpio) < 2) {
            $fail('El campo :attribute debe contener al menos 2 letras.');
        }
    }
}
