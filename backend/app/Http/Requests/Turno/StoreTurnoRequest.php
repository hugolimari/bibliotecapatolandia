<?php

namespace App\Http\Requests\Turno;

use App\Models\Turno;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTurnoRequest extends FormRequest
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
                'required',
                'integer',
                Rule::exists('users', 'id')
                    ->whereIn('rol', ['gerente', 'cajero'])
                    ->where('activo', true),
            ],
            'fecha' => ['required', 'date'],
            'hora_inicio' => ['required', 'date_format:H:i,H:i:s'],
            'hora_fin' => ['required', 'date_format:H:i,H:i:s'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['empleado_id', 'fecha', 'hora_inicio', 'hora_fin'])) {
                return;
            }

            $inicio = $this->normalizarHora((string) $this->input('hora_inicio'));
            $fin = $this->normalizarHora((string) $this->input('hora_fin'));

            if ($fin <= $inicio) {
                $validator->errors()->add('hora_fin', 'La hora de fin debe ser posterior a la hora de inicio.');

                return;
            }

            $empleadoId = (int) $this->input('empleado_id');
            $fecha = (string) $this->input('fecha');

            $turnosExistentes = Turno::query()
                ->where('empleado_id', $empleadoId)
                ->whereDate('fecha', $fecha)
                ->get(['id', 'hora_inicio', 'hora_fin']);

            foreach ($turnosExistentes as $existente) {
                $exInicio = $this->normalizarHora((string) $existente->hora_inicio);
                $exFin = $this->normalizarHora((string) $existente->hora_fin);

                if ($inicio < $exFin && $fin > $exInicio) {
                    $validator->errors()->add(
                        'hora_inicio',
                        'El empleado ya tiene un turno registrado que se solapa con este horario en la misma fecha.'
                    );

                    return;
                }
            }
        });
    }

    private function normalizarHora(string $hora): string
    {
        return strlen($hora) === 5 ? $hora.':00' : substr($hora, 0, 8);
    }
}
