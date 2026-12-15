<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UrlPortadaValida implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $limpia = trim($value);
        $esRutaLocal = str_starts_with($limpia, '/portadas/') || str_starts_with($limpia, '/storage/');
        $esUrlHttp = preg_match('/^https?:\/\//i', $limpia) === 1
            && filter_var($limpia, FILTER_VALIDATE_URL) !== false;

        if (! $esRutaLocal && ! $esUrlHttp) {
            $fail('La URL de portada debe ser una ruta local válida o una URL http/https.');
        }
    }
}
