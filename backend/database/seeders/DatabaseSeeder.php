<?php

namespace Database\Seeders;

use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Pobla usuarios de prueba, turnos iniciales, catálogo e historial de ventas.
     */
    public function run(): void
    {
        $gerente = User::firstOrNew(['email' => 'gerente@patolandia.bo']);
        $gerente->forceFill([
            'nombre' => 'Elena Morales (Gerente)',
            'password' => Hash::make('Gerente123!'),
            'rol' => 'gerente',
            'cargo' => 'Gerente General',
            'activo' => true,
        ])->save();

        $cajero1 = User::firstOrNew(['email' => 'cajero1@patolandia.bo']);
        $cajero1->forceFill([
            'nombre' => 'Mateo Quispe',
            'password' => Hash::make('Cajero123!'),
            'rol' => 'cajero',
            'cargo' => 'Cajero Matutino',
            'activo' => true,
        ])->save();

        $cajero2 = User::firstOrNew(['email' => 'cajero2@patolandia.bo']);
        $cajero2->forceFill([
            'nombre' => 'Lucía Fernández',
            'password' => Hash::make('Cajero123!'),
            'rol' => 'cajero',
            'cargo' => 'Cajero Vespertino',
            'activo' => true,
        ])->save();

        $invitado1 = User::firstOrNew(['email' => 'invitado@patolandia.bo']);
        $invitado1->forceFill([
            'nombre' => 'Carlos Mendoza',
            'password' => Hash::make('Invitado123!'),
            'rol' => 'invitado',
            'cargo' => null,
            'activo' => true,
        ])->save();

        $invitado2 = User::firstOrNew(['email' => 'lectora@patolandia.bo']);
        $invitado2->forceFill([
            'nombre' => 'Sofía Paredes',
            'password' => Hash::make('Invitado123!'),
            'rol' => 'invitado',
            'cargo' => null,
            'activo' => true,
        ])->save();

        if (! Turno::query()->exists()) {
            $hoy = CarbonImmutable::today()->toDateString();
            $manana = CarbonImmutable::tomorrow()->toDateString();

            Turno::create([
                'empleado_id' => $cajero1->id,
                'fecha' => $hoy,
                'hora_inicio' => '08:00:00',
                'hora_fin' => '14:00:00',
                'observaciones' => 'Apertura de librería y recepción de sala.',
            ]);

            Turno::create([
                'empleado_id' => $cajero2->id,
                'fecha' => $hoy,
                'hora_inicio' => '14:00:00',
                'hora_fin' => '20:00:00',
                'observaciones' => 'Atención vespertina y cierre de caja.',
            ]);

            Turno::create([
                'empleado_id' => $gerente->id,
                'fecha' => $manana,
                'hora_inicio' => '09:00:00',
                'hora_fin' => '13:00:00',
                'observaciones' => 'Supervisión administrativa y reposición.',
            ]);
        }

        $this->call([
            CatalogoSeeder::class,
            HistorialVentasSeeder::class,
            PrediccionesDemandaSeeder::class,
        ]);
    }
}
