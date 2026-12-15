<?php

namespace App\Services;

use App\Models\Caja;
use App\Models\DetalleVenta;
use App\Models\Libro;
use App\Models\MovimientoCaja;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class VentaService
{
    /**
     * Lista el historial de ventas; los cajeros solo consultan sus propias ventas.
     *
     * @param  array{desde?: string|null, hasta?: string|null, cajero_id?: int|string|null, limit?: int|string|null, per_page?: int|string|null}  $filtros
     * @return Collection<int, Venta>|LengthAwarePaginator
     */
    public function listar(User $actor, array $filtros = []): Collection|LengthAwarePaginator
    {
        $query = Venta::query()
            ->with([
                'detalles.libro:id,isbn,titulo,autor',
                'cajero:id,nombre,email',
                'cliente:id,nombre,email',
            ]);

        if ($actor->rol === 'cajero') {
            $query->where('cajero_id', $actor->id);
        } elseif (! empty($filtros['cajero_id'])) {
            $query->where('cajero_id', (int) $filtros['cajero_id']);
        }

        if (! empty($filtros['desde'])) {
            $desde = CarbonImmutable::parse((string) $filtros['desde'])->startOfDay();
            $query->where('fecha', '>=', $desde);
        }

        if (! empty($filtros['hasta'])) {
            $hasta = CarbonImmutable::parse((string) $filtros['hasta'])->endOfDay();
            $query->where('fecha', '<=', $hasta);
        }

        $query
            ->orderByDesc('fecha')
            ->orderByDesc('id');

        if (! empty($filtros['per_page'])) {
            return $query->paginate((int) $filtros['per_page']);
        }

        if (! empty($filtros['limit'])) {
            $query->limit((int) $filtros['limit']);
        }

        return $query->get();
    }

    /**
     * Registra una venta POS dentro de una transacción con bloqueo de inventario y abono en caja.
     *
     * @param  array{cliente_id?: int|null, metodo_pago: string, items: array<int, array{libro_id: int|string, cantidad: int|string}>}  $datos
     */
    public function registrar(User $cajero, array $datos): Venta
    {
        return DB::transaction(function () use ($cajero, $datos): Venta {
            $caja = Caja::query()
                ->where('empleado_id', $cajero->id)
                ->where('abierta', true)
                ->lockForUpdate()
                ->first();

            if ($caja === null) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Debes tener una caja abierta para registrar ventas.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $itemsAgrupados = $this->agruparYOrdenarItems($datos['items']);
            $libroIds = array_keys($itemsAgrupados);

            // Bloqueo ordenado por id ascendente para prevenir deadlocks entre ventas concurrentes.
            $libros = Libro::query()
                ->whereIn('id', $libroIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $total = '0.00';
            $detallesParaCrear = [];

            foreach ($itemsAgrupados as $libroId => $cantidad) {
                $libro = $libros->get($libroId);

                if ($libro === null) {
                    throw new HttpResponseException(response()->json([
                        'message' => "El libro #{$libroId} no existe.",
                    ], Response::HTTP_UNPROCESSABLE_ENTITY));
                }

                if ($libro->stock_venta < $cantidad) {
                    throw new HttpResponseException(response()->json([
                        'message' => "Stock insuficiente para \"{$libro->titulo}\". Disponible para venta: {$libro->stock_venta}.",
                    ], Response::HTTP_UNPROCESSABLE_ENTITY));
                }

                $precioUnitario = bcadd((string) $libro->precio_venta, '0', 2);
                $subtotal = bcmul($precioUnitario, (string) $cantidad, 2);
                $total = bcadd($total, $subtotal, 2);

                $detallesParaCrear[] = [
                    'libro' => $libro,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $precioUnitario,
                    'subtotal' => $subtotal,
                ];
            }

            $ahora = CarbonImmutable::now();

            $venta = Venta::create([
                'caja_id' => $caja->id,
                'cajero_id' => $cajero->id,
                'cliente_id' => $datos['cliente_id'] ?? null,
                'fecha' => $ahora,
                'total' => $total,
                'metodo_pago' => $datos['metodo_pago'],
            ]);

            foreach ($detallesParaCrear as $detalle) {
                /** @var Libro $libro */
                $libro = $detalle['libro'];
                $libro->stock_venta -= $detalle['cantidad'];
                $libro->save();

                DetalleVenta::create([
                    'venta_id' => $venta->id,
                    'libro_id' => $libro->id,
                    'cantidad' => $detalle['cantidad'],
                    'precio_unitario' => $detalle['precio_unitario'],
                    'subtotal' => $detalle['subtotal'],
                ]);
            }

            MovimientoCaja::create([
                'caja_id' => $caja->id,
                'tipo_movimiento' => 'ingreso',
                'origen_tipo' => 'venta',
                'origen_id' => $venta->id,
                'monto' => $total,
                'metodo_pago' => $datos['metodo_pago'],
                'descripcion' => "Venta #{$venta->id}",
                'created_at' => $ahora,
            ]);

            return $venta->load([
                'detalles.libro:id,isbn,titulo,autor',
                'cajero:id,nombre,email',
                'cliente:id,nombre,email',
            ]);
        });
    }

    /**
     * Agrupa cantidades por libro_id y ordena las claves ascendentemente.
     *
     * @param  array<int, array{libro_id: int|string, cantidad: int|string}>  $items
     * @return array<int, int>
     */
    private function agruparYOrdenarItems(array $items): array
    {
        $agrupados = [];

        foreach ($items as $item) {
            $libroId = (int) $item['libro_id'];
            $cantidad = (int) $item['cantidad'];
            $agrupados[$libroId] = ($agrupados[$libroId] ?? 0) + $cantidad;
        }

        ksort($agrupados, SORT_NUMERIC);

        return $agrupados;
    }
}
