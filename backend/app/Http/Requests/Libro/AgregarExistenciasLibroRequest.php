<?php

namespace App\Http\Requests\Libro;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AgregarExistenciasLibroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cantidad_venta' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'cantidad_sala' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $venta = (int) $this->input('cantidad_venta', 0);
                $sala = (int) $this->input('cantidad_sala', 0);

                if ($venta + $sala <= 0) {
                    $validator->errors()->add(
                        'cantidad_venta',
                        'Debes ingresar al menos una unidad para venta o sala.'
                    );
                }
            },
        ];
    }
}
