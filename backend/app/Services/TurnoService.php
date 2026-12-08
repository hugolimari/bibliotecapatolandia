<?php

namespace App\Services;

use App\Models\Turno;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class TurnoService
{
    /**
     * Lista todos los turnos con filtros opcionales de empleado y fecha.
     *
     * @param  array{empleado_id?: int|string|null, fecha?: string|null}  $filtros
     * @return Collection<int, Turno>
     */
    public function listar(array $filtros = []): Collection
    {
        return Turno::query()
            ->with('empleado:id,nombre,email,rol,cargo')
            ->when(! empty($filtros['empleado_id']), fn ($q) => $q->where('empleado_id', $filtros['empleado_id']))
            ->when(! empty($filtros['fecha']), fn ($q) => $q->whereDate('fecha', $filtros['fecha']))
            ->orderByDesc('fecha')
            ->orderBy('hora_inicio')
            ->get();
    }

    /**
     * Lista los turnos asignados exclusivamente al empleado autenticado.
     *
     * @return Collection<int, Turno>
     */
    public function misTurnos(User $empleado): Collection
    {
        return Turno::query()
            ->where('empleado_id', $empleado->id)
            ->orderByDesc('fecha')
            ->orderBy('hora_inicio')
            ->get();
    }

    /**
     * Registra un nuevo turno laboral.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): Turno
    {
        $turno = Turno::create($datos);

        return $turno->load('empleado:id,nombre,email,rol,cargo');
    }

    /**
     * Actualiza un turno existente.
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(Turno $turno, array $datos): Turno
    {
        $turno->update($datos);

        return $turno->refresh()->load('empleado:id,nombre,email,rol,cargo');
    }

    /**
     * Elimina un turno.
     */
    public function eliminar(Turno $turno): void
    {
        $turno->delete();
    }
}
