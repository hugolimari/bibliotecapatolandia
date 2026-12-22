<?php

namespace App\Services;

use App\Models\HorarioAtencion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class HorarioAtencionService
{
    /**
     * Devuelve los 7 días de horario ordenados de Lunes (1) a Domingo (7).
     * Garantiza valores iniciales idempotentes si la tabla estuviera vacía.
     *
     * @return Collection<int, HorarioAtencion>
     */
    public function listar(): Collection
    {
        $horarios = HorarioAtencion::query()
            ->orderBy('dia_semana')
            ->get();

        if ($horarios->count() < 7) {
            $this->asegurarDiasPorDefecto();
            $horarios = HorarioAtencion::query()
                ->orderBy('dia_semana')
                ->get();
        }

        return $horarios;
    }

    /**
     * Actualiza de forma atómica los horarios enviados por gerencia.
     *
     * @param  array<int, array{dia_semana: int, abierto: bool, abierto_todo_el_dia: bool, hora_apertura?: string|null, hora_cierre?: string|null}>  $items
     * @return Collection<int, HorarioAtencion>
     */
    public function actualizar(array $items): Collection
    {
        DB::transaction(function () use ($items): void {
            foreach ($items as $item) {
                $todoElDia = (bool) $item['abierto_todo_el_dia'];
                $abierto = (bool) $item['abierto'];
                $apertura = $todoElDia
                    ? '00:00:00'
                    : $this->normalizarHora($item['hora_apertura'] ?? '08:30:00');
                $cierre = $todoElDia
                    ? '23:59:59'
                    : $this->normalizarHora($item['hora_cierre'] ?? '20:30:00');

                HorarioAtencion::query()->updateOrCreate(
                    ['dia_semana' => (int) $item['dia_semana']],
                    [
                        'abierto' => $abierto,
                        'abierto_todo_el_dia' => $abierto && $todoElDia,
                        'hora_apertura' => $apertura,
                        'hora_cierre' => $cierre,
                    ]
                );
            }
        });

        return $this->listar();
    }

    /**
     * Obtiene el horario efectivo correspondiente a la fecha indicada.
     */
    public function paraFecha(CarbonImmutable $fecha): HorarioAtencion
    {
        $dia = $fecha->dayOfWeekIso; // 1 = Lunes .. 7 = Domingo
        $registro = HorarioAtencion::query()
            ->where('dia_semana', $dia)
            ->first();

        if ($registro !== null) {
            return $registro;
        }

        $this->asegurarDiasPorDefecto();

        return HorarioAtencion::query()
            ->where('dia_semana', $dia)
            ->firstOrFail();
    }

    /**
     * Serializa los horarios para clientes públicos y el microservicio de IA.
     *
     * @return array<int, array{dia_semana: int, nombre_dia: string, abierto: bool, abierto_todo_el_dia: bool, hora_apertura: string, hora_cierre: string}>
     */
    public function paraApi(): array
    {
        return $this->listar()->map(fn (HorarioAtencion $h): array => [
            'dia_semana' => (int) $h->dia_semana,
            'nombre_dia' => $h->nombre_dia,
            'abierto' => (bool) $h->abierto,
            'abierto_todo_el_dia' => (bool) $h->abierto_todo_el_dia,
            'hora_apertura' => substr((string) $h->hora_apertura, 0, 5),
            'hora_cierre' => substr((string) $h->hora_cierre, 0, 5),
        ])->values()->all();
    }

    private function asegurarDiasPorDefecto(): void
    {
        $existentes = HorarioAtencion::query()->pluck('dia_semana')->all();

        for ($dia = 1; $dia <= 7; $dia++) {
            if (! in_array($dia, $existentes, true)) {
                HorarioAtencion::query()->create([
                    'dia_semana' => $dia,
                    'abierto' => true,
                    'abierto_todo_el_dia' => true,
                    'hora_apertura' => '00:00:00',
                    'hora_cierre' => '23:59:59',
                ]);
            }
        }
    }

    private function normalizarHora(string $hora): string
    {
        $limpia = trim($hora);
        if (strlen($limpia) === 5) {
            return "{$limpia}:00";
        }

        return $limpia;
    }
}
