<?php

namespace App\Http\Requests\Turno;

use App\Models\Turno;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTurnoRequest extends FormRequest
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
            'empleado_id' => [
                'sometimes',
                'integer',
                Rule::exists('users', 'id')->whereIn('rol', ['gerente', 'cajero']),
            ],
            'fecha' => ['sometimes', 'date'],
            'hora_inicio' => ['sometimes', 'date_format:H:i'],
            'hora_fin' => ['sometimes', 'date_format:H:i'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var Turno|null $turno */
            $turno = $this->route('turno');
            $inicio = $this->input('hora_inicio', $turno?->hora_inicio);
            $fin = $this->input('hora_fin', $turno?->hora_fin);

            if ($inicio && $fin) {
                $inicioNorm = substr((string) $inicio, 0, 5);
                $finNorm = substr((string) $fin, 0, 5);
                if ($finNorm <= $inicioNorm) {
                    $validator->errors()->add('hora_fin', 'La hora de fin debe ser posterior a la hora de inicio.');
                }
            }
        });
    }
}
