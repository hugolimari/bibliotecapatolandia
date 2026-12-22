<?php

namespace App\Http\Requests\Horario;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateHorariosRequest extends FormRequest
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
            'horarios' => ['required', 'array', 'min:1', 'max:7'],
            'horarios.*.dia_semana' => ['required', 'integer', 'between:1,7', 'distinct'],
            'horarios.*.abierto' => ['required', 'boolean'],
            'horarios.*.abierto_todo_el_dia' => ['required', 'boolean'],
            'horarios.*.hora_apertura' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'horarios.*.hora_cierre' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $horarios = $this->input('horarios', []);
                if (! is_array($horarios)) {
                    return;
                }

                foreach ($horarios as $idx => $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $abierto = filter_var($item['abierto'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $todoElDia = filter_var($item['abierto_todo_el_dia'] ?? false, FILTER_VALIDATE_BOOLEAN);

                    if (! $abierto || $todoElDia) {
                        continue;
                    }

                    $apertura = substr((string) ($item['hora_apertura'] ?? ''), 0, 5);
                    $cierre = substr((string) ($item['hora_cierre'] ?? ''), 0, 5);

                    if ($apertura === '' || $cierre === '') {
                        $validator->errors()->add(
                            "horarios.{$idx}.hora_apertura",
                            'Indica la hora de apertura y cierre cuando el día está abierto con horario fijo.'
                        );
                        continue;
                    }

                    if ($cierre <= $apertura) {
                        $validator->errors()->add(
                            "horarios.{$idx}.hora_cierre",
                            'La hora de cierre debe ser posterior a la hora de apertura.'
                        );
                    }
                }
            },
        ];
    }
}
