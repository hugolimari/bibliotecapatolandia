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
                Rule::exists('users', 'id')
                    ->whereIn('rol', ['gerente', 'cajero'])
                    ->where('activo', true),
            ],
            'fecha' => ['sometimes', 'date'],
            'hora_inicio' => ['sometimes', 'date_format:H:i,H:i:s'],
            'hora_fin' => ['sometimes', 'date_format:H:i,H:i:s'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['empleado_id', 'fecha', 'hora_inicio', 'hora_fin'])) {
                return;
            }

            /** @var Turno|null $turno */
            $turno = $this->route('turno');
            $inicioRaw = $this->input('hora_inicio', $turno?->hora_inicio);
            $finRaw = $this->input('hora_fin', $turno?->hora_fin);

            if (! $inicioRaw || ! $finRaw) {
                return;
            }

            $inicio = $this->normalizarHora((string) $inicioRaw);
            $fin = $this->normalizarHora((string) $finRaw);

            if ($fin <= $inicio) {
                $validator->errors()->add('hora_fin', 'La hora de fin debe ser posterior a la hora de inicio.');

                return;
            }

            $empleadoId = (int) $this->input('empleado_id', $turno?->empleado_id);
            $fecha = $this->input('fecha') ?? $turno?->fecha?->toDateString();

            if ($empleadoId <= 0 || ! $fecha) {
                return;
            }

            $turnosExistentes = Turno::query()
                ->where('empleado_id', $empleadoId)
                ->whereDate('fecha', (string) $fecha)
                ->when($turno !== null, fn ($q) => $q->where('id', '!=', $turno->id))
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
