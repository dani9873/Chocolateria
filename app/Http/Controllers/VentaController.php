<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Models\Cliente;
use App\Models\Producto;
use App\Models\EstadoVenta;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class VentaController extends Controller
{
    public function index()
    {
        $ventas = Venta::with(['cliente:id,nombre', 'productos:id,nombre,precio', 'estados:id,nombre', 'usuario:id,name'])
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('Modules/Ventas', [
            'ventas' => $ventas,
            'clientes' => Cliente::orderBy('nombre')->get(['id', 'nombre']),
            'productos' => Producto::orderBy('nombre')->get(['id', 'nombre', 'precio', 'cantidadDisponible']),
            'estados' => EstadoVenta::orderBy('id')->get(['id', 'nombre']),
            'estadosAnulados' => Venta::ESTADOS_ANULADOS,
            'ventasPorMes' => $this->ventasUltimos12Meses(),
        ]);
    }

    public function store(Request $request)
    {
        $this->validar($request);
        $lineas = $this->consolidarLineas($request->productos);

        DB::transaction(function () use ($request, $lineas) {
            $venta = Venta::create([
                'fecha' => $request->fecha,
                'cliente_id' => $request->cliente_id,
                'usuario_id' => auth()->id(),
                'total' => 0,
            ]);

            if (! Venta::estadoEsAnulado($request->estado)) {
                $this->descontarStock($lineas);
            }

            $venta->update(['total' => $this->guardarLineas($venta, $lineas)]);
            $venta->estados()->sync([$request->estado]);
        });

        return redirect()->route('ventas.index')->with('success', 'Venta creada exitosamente.');
    }

    public function update(Request $request, Venta $venta)
    {
        $this->validar($request);
        $lineas = $this->consolidarLineas($request->productos);

        DB::transaction(function () use ($request, $venta, $lineas) {
            // Si la venta había descontado stock, se devuelve antes de aplicar las nuevas líneas.
            if (! $venta->estaAnulada()) {
                $this->devolverStock($venta);
            }

            if (! Venta::estadoEsAnulado($request->estado)) {
                $this->descontarStock($lineas);
            }

            $venta->productos()->detach();
            $total = $this->guardarLineas($venta, $lineas);

            $venta->update([
                'fecha' => $request->fecha,
                'cliente_id' => $request->cliente_id,
                'total' => $total,
            ]);
            $venta->estados()->sync([$request->estado]);
        });

        return redirect()->route('ventas.index')->with('success', 'Venta actualizada exitosamente.');
    }

    public function updateEstado(Request $request, $id)
    {
        $request->validate([
            'estado' => 'required|exists:estados_ventas,id',
        ]);

        $venta = Venta::with('productos')->findOrFail($id);

        try {
            DB::transaction(function () use ($request, $venta) {
                $eraAnulada = $venta->estaAnulada();
                $seraAnulada = Venta::estadoEsAnulado($request->estado);

                if (! $eraAnulada && $seraAnulada) {
                    $this->devolverStock($venta);
                } elseif ($eraAnulada && ! $seraAnulada) {
                    $this->descontarStock($venta->productos->mapWithKeys(fn ($p) => [$p->id => $p->pivot->cantidad])->all());
                }

                $venta->estados()->sync([$request->estado]);
            });
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json([
            'success' => 'Estado de la venta actualizado exitosamente.',
            'venta' => Venta::with(['cliente', 'productos', 'estados', 'usuario'])->findOrFail($id),
        ]);
    }

    public function destroy(Venta $venta)
    {
        DB::transaction(function () use ($venta) {
            if (! $venta->estaAnulada()) {
                $this->devolverStock($venta);
            }

            $venta->productos()->detach();
            $venta->estados()->detach();
            $venta->delete();
        });

        return redirect()->route('ventas.index')->with('success', 'Venta eliminada y stock devuelto.');
    }

    private function validar(Request $request): void
    {
        $request->validate([
            'fecha' => 'required|date',
            'cliente_id' => 'required|exists:clientes,id',
            'productos' => 'required|array|min:1',
            'productos.*.id' => 'required|exists:productos,id',
            'productos.*.cantidad' => 'required|integer|min:1',
            'estado' => 'required|exists:estados_ventas,id',
        ], [
            'productos.required' => 'Agrega al menos un producto.',
            'productos.*.id.required' => 'Selecciona el producto en cada línea.',
            'productos.*.cantidad.min' => 'La cantidad debe ser al menos 1.',
        ]);
    }

    /**
     * Une líneas repetidas del mismo producto: [producto_id => cantidad].
     */
    private function consolidarLineas(array $productos): array
    {
        $lineas = [];
        foreach ($productos as $p) {
            $lineas[$p['id']] = ($lineas[$p['id']] ?? 0) + (int) $p['cantidad'];
        }
        return $lineas;
    }

    private function descontarStock(array $lineas): void
    {
        $productos = Producto::whereIn('id', array_keys($lineas))->lockForUpdate()->get()->keyBy('id');
        $faltantes = [];

        foreach ($lineas as $id => $cantidad) {
            $producto = $productos[$id];
            if ($producto->cantidadDisponible < $cantidad) {
                $faltantes[] = "{$producto->nombre} (disponible: {$producto->cantidadDisponible}, pedido: {$cantidad})";
            }
        }

        if ($faltantes) {
            throw ValidationException::withMessages([
                'productos' => 'Stock insuficiente: ' . implode('; ', $faltantes) . '.',
            ]);
        }

        foreach ($lineas as $id => $cantidad) {
            $productos[$id]->decrement('cantidadDisponible', $cantidad);
        }
    }

    private function devolverStock(Venta $venta): void
    {
        foreach ($venta->productos()->get() as $producto) {
            $producto->increment('cantidadDisponible', $producto->pivot->cantidad);
        }
    }

    /**
     * Asocia las líneas a la venta y devuelve el total calculado con los precios actuales.
     */
    private function guardarLineas(Venta $venta, array $lineas): float
    {
        $precios = Producto::whereIn('id', array_keys($lineas))->pluck('precio', 'id');
        $total = 0;

        foreach ($lineas as $id => $cantidad) {
            $venta->productos()->attach($id, ['cantidad' => $cantidad]);
            $total += $precios[$id] * $cantidad;
        }

        return round($total, 2);
    }

    private function ventasUltimos12Meses(): array
    {
        $inicio = Carbon::now()->startOfMonth()->subMonths(11);

        $totales = Venta::validas()
            ->where('fecha', '>=', $inicio->toDateString())
            ->get(['fecha', 'total'])
            ->groupBy(fn ($v) => $v->fecha->format('Y-m'))
            ->map(fn ($grupo) => round($grupo->sum('total'), 2));

        $serie = [];
        for ($mes = $inicio->copy(); $mes <= Carbon::now(); $mes->addMonth()) {
            $clave = $mes->format('Y-m');
            $serie[] = [
                'periodo' => $clave,
                'etiqueta' => ucfirst($mes->locale('es')->translatedFormat('M Y')),
                'total' => $totales[$clave] ?? 0,
            ];
        }

        return $serie;
    }
}
