<?php

namespace App\Rules;

use App\Models\Libro;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IsbnUnicoNormalizado implements ValidationRule
{
    public function __construct(
        private readonly ?int $excluirLibroId = null
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $compacto = strtoupper((string) preg_replace('/[\-\s]+/', '', trim($value)));
        if ($compacto === '') {
            return;
        }

        $query = Libro::query()
            ->whereRaw("REPLACE(REPLACE(UPPER(isbn), '-', ''), ' ', '') = ?", [$compacto]);

        if ($this->excluirLibroId !== null) {
            $query->where('id', '!=', $this->excluirLibroId);
        }

        if ($query->exists()) {
            $fail('Ya existe un libro registrado con este ISBN.');
        }
    }
}
