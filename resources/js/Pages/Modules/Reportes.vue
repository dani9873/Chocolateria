<script setup>
import { ref, computed, onMounted } from 'vue';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import ExportarMenu from '@/Components/ExportarMenu.vue';
import { Bar } from 'vue-chartjs';
import { Chart as ChartJS, Title, Tooltip, Legend, BarElement, LinearScale, CategoryScale } from 'chart.js';
import { aNumero, formatoMoneda, formatoNumero, formatoFecha, TIPOS_CLIENTE } from '@/utils/formato';

ChartJS.register(Title, Tooltip, Legend, BarElement, LinearScale, CategoryScale);

const input = 'border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm text-sm';

const periodo = ref('mensual');
const fechaInicio = ref('');
const fechaFin = ref('');
const diasInactivo = ref(45);
const diasSinRotacion = ref(60);
const datos = ref(null);
const cargando = ref(false);
const error = ref('');

const cargar = async () => {
    cargando.value = true;
    error.value = '';
    try {
        const params = { dias_inactivo: diasInactivo.value, dias_sin_rotacion: diasSinRotacion.value };
        if (periodo.value === 'personalizado') {
            if (!fechaInicio.value || !fechaFin.value) { error.value = 'Elige la fecha de inicio y la de fin.'; return; }
            params.fecha_inicio = fechaInicio.value;
            params.fecha_fin = fechaFin.value;
        } else {
            params.periodo = periodo.value;
        }
        datos.value = (await axios.get(route('api.reportes'), { params })).data;
    } catch (e) {
        error.value = e.response?.data?.message ?? 'No se pudo cargar el reporte.';
    } finally {
        cargando.value = false;
    }
};
onMounted(cargar);

const FORMATO = {
    moneda: formatoMoneda, entero: (v) => formatoNumero(v, 0), numero: (v) => formatoNumero(v, 2),
    porcentaje: (v) => `${formatoNumero(v, 1)}%`,
};
const celda = (valor, formato) => (valor === null || valor === undefined || valor === '' ? '—' : formato && typeof valor === 'number' ? FORMATO[formato](valor) : valor);

const rango = computed(() => (datos.value ? `${formatoFecha(datos.value.rango.inicio)} – ${formatoFecha(datos.value.rango.fin)}` : ''));
const hoy = (f) => (f ? formatoFecha(f) : '—');

// Cada sección se define una vez y sirve para la pantalla, el Excel y el PDF.
const secciones = computed(() => {
    const d = datos.value;
    if (!d) return [];
    return [
        { id: 'productos', titulo: 'Ventas y margen por producto', nota: 'Ingresos de línea (antes de descuentos generales y cupones). Costo = receta + mano de obra por unidad.',
            columnas: [{ k: 'nombre', t: 'Producto', w: 30 }, { k: 'categoria', t: 'Categoría', w: 15 }, { k: 'unidades', t: 'Unidades', f: 'entero', total: true, w: 12 },
                { k: 'ingresos', t: 'Ingresos', f: 'moneda', total: true, w: 15 }, { k: 'costo', t: 'Costo real', f: 'moneda', total: true, w: 15 },
                { k: 'margen', t: 'Margen', f: 'moneda', total: true, w: 15 }, { k: 'margenPct', t: 'Margen %', f: 'porcentaje', w: 12 }],
            filas: d.porProducto },
        { id: 'categorias', titulo: 'Ventas por categoría',
            columnas: [{ k: 'categoria', t: 'Categoría', w: 24 }, { k: 'unidades', t: 'Unidades', f: 'entero', total: true, w: 12 }, { k: 'ingresos', t: 'Ingresos', f: 'moneda', total: true, w: 15 },
                { k: 'costo', t: 'Costo real', f: 'moneda', total: true, w: 15 }, { k: 'margen', t: 'Margen', f: 'moneda', total: true, w: 15 }, { k: 'margenPct', t: 'Margen %', f: 'porcentaje', w: 12 }],
            filas: d.porCategoria },
        { id: 'usuarios', titulo: 'Ventas por usuario',
            columnas: [{ k: 'nombre', t: 'Usuario', w: 26 }, { k: 'ventas', t: 'Ventas', f: 'entero', total: true, w: 12 }, { k: 'total', t: 'Total', f: 'moneda', total: true, w: 16 }, { k: 'ticket', t: 'Ticket promedio', f: 'moneda', w: 16 }],
            filas: d.porUsuario },
        { id: 'dias', titulo: 'Ventas por día de la semana',
            columnas: [{ k: 'nombre', t: 'Día', w: 16 }, { k: 'ventas', t: 'Ventas', f: 'entero', total: true, w: 12 }, { k: 'total', t: 'Total', f: 'moneda', total: true, w: 16 }],
            filas: d.porDiaSemana },
        { id: 'horas', titulo: 'Ventas por hora del día',
            columnas: [{ k: 'nombre', t: 'Hora', w: 12 }, { k: 'ventas', t: 'Ventas', f: 'entero', total: true, w: 12 }, { k: 'total', t: 'Total', f: 'moneda', total: true, w: 16 }],
            filas: d.porHora },
        { id: 'mejores', titulo: 'Mejores clientes del período',
            columnas: [{ k: 'nombre', t: 'Cliente', w: 28 }, { k: 'tipo', t: 'Tipo', w: 18 }, { k: 'ventas', t: 'Ventas', f: 'entero', w: 10 }, { k: 'total', t: 'Total', f: 'moneda', w: 15 },
                { k: 'ticket', t: 'Ticket promedio', f: 'moneda', w: 15 }, { k: 'ultima', t: 'Última compra', w: 14 }],
            filas: d.mejoresClientes.map((c) => ({ ...c, tipo: TIPOS_CLIENTE[c.tipo] ?? c.tipo, ultima: hoy(c.ultima) })) },
        { id: 'recuperar', titulo: `Clientes por recuperar (más de ${d.parametros.diasInactivo} días sin comprar)`, nota: 'Ordenados por lo que han comprado históricamente. Revisa sus preferencias antes de contactarlos.',
            columnas: [{ k: 'nombre', t: 'Cliente', w: 26 }, { k: 'telefono', t: 'Teléfono', w: 13 }, { k: 'tipo', t: 'Tipo', w: 16 }, { k: 'dias', t: 'Días sin comprar', f: 'entero', w: 15 },
                { k: 'ultima', t: 'Última compra', w: 14 }, { k: 'ventas', t: 'Compras', f: 'entero', w: 10 }, { k: 'total', t: 'Total histórico', f: 'moneda', w: 16 }, { k: 'preferencias', t: 'Preferencias', w: 26 }],
            filas: d.clientesPorRecuperar.map((c) => ({ ...c, tipo: TIPOS_CLIENTE[c.tipo] ?? c.tipo, ultima: hoy(c.ultima) })) },
        { id: 'sinrotacion', titulo: `Productos sin rotación (sin ventas en ${d.parametros.diasSinRotacion} días)`, nota: 'Dinero parado en inventario: considera una promoción o dejar de producirlos.',
            columnas: [{ k: 'nombre', t: 'Producto', w: 30 }, { k: 'categoria', t: 'Categoría', w: 15 }, { k: 'stock', t: 'Stock', f: 'entero', total: true, w: 10 }, { k: 'valor', t: 'Valor a costo', f: 'moneda', total: true, w: 16 },
                { k: 'ultima', t: 'Última venta', w: 14 }, { k: 'dias', t: 'Días sin venta', f: 'entero', w: 14 }],
            filas: d.sinRotacion.map((p) => ({ ...p, ultima: p.ultima ? hoy(p.ultima) : 'Nunca' })) },
        { id: 'cobrar', titulo: 'Cuentas por cobrar (antigüedad de saldos)', nota: 'Corriente = aún no vence. Los días se cuentan desde la fecha de vencimiento.',
            columnas: [{ k: 'cliente', t: 'Cliente', w: 28 }, { k: 'telefono', t: 'Teléfono', w: 13 }, { k: 'ventas', t: 'Ventas', f: 'entero', total: true, w: 10 }, { k: 'corriente', t: 'Corriente', f: 'moneda', total: true, w: 14 },
                { k: 'd1_30', t: '1–30 días', f: 'moneda', total: true, w: 14 }, { k: 'd31_60', t: '31–60 días', f: 'moneda', total: true, w: 14 }, { k: 'd60mas', t: 'Más de 60', f: 'moneda', total: true, w: 14 }, { k: 'total', t: 'Total', f: 'moneda', total: true, w: 15 }],
            filas: d.cuentasPorCobrar.filas },
        { id: 'pagar', titulo: 'Cuentas por pagar a proveedores',
            columnas: [{ k: 'proveedor', t: 'Proveedor', w: 28 }, { k: 'ordenes', t: 'Órdenes', f: 'entero', total: true, w: 10 }, { k: 'total', t: 'Por pagar', f: 'moneda', total: true, w: 15 }, { k: 'vence', t: 'Vence', w: 14 }, { k: 'estado', t: 'Estado', w: 12 }],
            filas: d.cuentasPorPagar.filas.map((p) => ({ ...p, vence: hoy(p.vence), estado: p.vencida ? 'Vencida' : 'En plazo' })) },
        { id: 'gastos', titulo: 'Gastos de operación por categoría',
            columnas: [{ k: 'categoria', t: 'Categoría', w: 32 }, { k: 'cantidad', t: 'Registros', f: 'entero', total: true, w: 11 }, { k: 'total', t: 'Total', f: 'moneda', total: true, w: 16 }],
            filas: d.gastosPorCategoria },
        { id: 'metas', titulo: `Metas de ventas ${d.metas.anio}`,
            columnas: [{ k: 'nombre', t: 'Mes', w: 16 }, { k: 'meta', t: 'Meta', f: 'moneda', total: true, w: 15 }, { k: 'real', t: 'Ventas reales', f: 'moneda', total: true, w: 15 }, { k: 'pct', t: 'Cumplimiento', f: 'porcentaje', w: 14 }],
            filas: d.metas.meses.map((m) => ({ nombre: m.nombre, meta: aNumero(m.meta), real: aNumero(m.real), pct: m.meta ? Math.round(m.real / m.meta * 1000) / 10 : null })) },
        { id: 'vencimientos', titulo: 'Lotes vencidos o por vencer (30 días)',
            columnas: [{ k: 'nombre', t: 'Producto / materia prima', w: 30 }, { k: 'lote', t: 'Lote', w: 16 }, { k: 'vence', t: 'Vence', w: 13 }, { k: 'dias', t: 'Días', f: 'entero', w: 9 }, { k: 'restante', t: 'En existencia', f: 'numero', w: 14 }, { k: 'unidad', t: 'Unidad', w: 10 }],
            filas: d.vencimientos.map((l) => ({ ...l, vence: hoy(l.vence) })) },
    ];
});

const seccion = (id) => secciones.value.find((s) => s.id === id);

const hojas = () => [
    {
        nombre: 'Resumen', titulo: 'Chocolatería · Reporte de resultados', subtitulo: `Período: ${rango.value}`, sinFiltro: true,
        columnas: [{ clave: 'concepto', titulo: 'Concepto', ancho: 36 }, { clave: 'valor', titulo: 'Valor', ancho: 20, alinear: 'right' }],
        filas: resumenFilas.value.map((r) => ({ concepto: r.titulo, valor: { valor: r.valor ?? 'Sin datos', formato: r.valor === null || r.valor === undefined ? 'texto' : r.pct ? 'porcentaje' : 'moneda' } })),
    },
    ...secciones.value.filter((s) => s.filas.length).map((s) => ({
        nombre: s.titulo.replace(/\s*\(.*\)/, '').slice(0, 31), titulo: `Chocolatería · ${s.titulo}`, subtitulo: `Período: ${rango.value}`,
        columnas: s.columnas.map((c) => ({ clave: c.k, titulo: c.t, formato: c.f, ancho: c.w, total: c.total })),
        filas: s.filas,
    })),
];

const resumenFilas = computed(() => {
    const r = datos.value?.resumen;
    if (!r) return [];
    return [
        { titulo: 'Ventas', valor: r.ventas, detalle: `${r.cantidad} venta(s)` },
        { titulo: 'Costo real de lo vendido', valor: r.costoProductos, detalle: 'Receta + mano de obra' },
        { titulo: 'Margen bruto', valor: r.margenBruto, detalle: 'Ventas − costo real' },
        { titulo: 'Gastos de operación', valor: r.gastosOperacion, detalle: 'Alquiler, sueldos, servicios...' },
        { titulo: 'Utilidad operativa', valor: r.utilidadOperativa, detalle: r.margenOperativo === null ? 'Sin ventas' : `${formatoNumero(r.margenOperativo, 1)}% de las ventas`, destacar: true },
        { titulo: 'Margen operativo', valor: r.margenOperativo, pct: true },
    ];
});

// ---- Gráficos ----
const opcionesBarra = (formato) => ({
    responsive: true, maintainAspectRatio: false,
    plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => formato(c.parsed.y) } } },
    scales: { y: { beginAtZero: true, ticks: { callback: (v) => formato(v) } } },
});
const barra = (filas, campo) => ({ labels: filas.map((f) => f.nombre), datasets: [{ data: filas.map((f) => f[campo]), backgroundColor: '#257de0', borderRadius: 4 }] });

const imprimirPdf = ref(false);
</script>

<template>
    <AppLayout title="Reportes">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Reportes</h2>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <div class="bg-white shadow sm:rounded-lg p-4 flex flex-wrap items-end gap-3">
                    <label class="text-sm text-gray-600">Período
                        <select v-model="periodo" :class="input" class="block mt-1">
                            <option value="diario">Hoy</option><option value="semanal">Últimos 7 días</option><option value="mensual">Este mes</option>
                            <option value="anual">Este año</option><option value="personalizado">Personalizado</option>
                        </select>
                    </label>
                    <template v-if="periodo === 'personalizado'">
                        <label class="text-sm text-gray-600">Desde <input v-model="fechaInicio" type="date" :class="input" class="block mt-1" /></label>
                        <label class="text-sm text-gray-600">Hasta <input v-model="fechaFin" type="date" :min="fechaInicio || undefined" :class="input" class="block mt-1" /></label>
                    </template>
                    <label class="text-sm text-gray-600">Cliente inactivo desde (días) <input v-model.number="diasInactivo" type="number" min="7" max="730" :class="input" class="block mt-1 w-24" /></label>
                    <label class="text-sm text-gray-600">Sin rotación desde (días) <input v-model.number="diasSinRotacion" type="number" min="7" max="730" :class="input" class="block mt-1 w-24" /></label>
                    <button type="button" @click="cargar" :disabled="cargando"
                        class="inline-flex items-center px-4 py-2 bg-gray-800 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 disabled:opacity-25 transition">
                        {{ cargando ? 'Cargando...' : 'Actualizar' }}
                    </button>
                    <div class="ml-auto"><ExportarMenu :hojas="hojas" :archivo="`reporte_${datos?.rango.inicio ?? ''}_${datos?.rango.fin ?? ''}`" etiqueta="Reporte completo" :disabled="!datos || cargando" /></div>
                </div>
                <p v-if="error" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ error }}</p>

                <template v-if="datos">
                    <p class="text-sm text-gray-500">Período analizado: <strong>{{ rango }}</strong></p>

                    <!-- Resumen de resultados -->
                    <section class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                        <div v-for="r in resumenFilas.filter((x) => !x.pct)" :key="r.titulo" class="rounded-lg border bg-white p-4"
                            :class="r.destacar ? (r.valor >= 0 ? 'border-green-300 bg-green-50' : 'border-red-300 bg-red-50') : 'border-gray-200'">
                            <p class="text-xs text-gray-500 uppercase">{{ r.titulo }}</p>
                            <p class="text-xl font-bold tabular-nums" :class="r.destacar ? (r.valor >= 0 ? 'text-green-800' : 'text-red-700') : ''">{{ formatoMoneda(r.valor) }}</p>
                            <p class="text-xs text-gray-500">{{ r.detalle }}</p>
                        </div>
                    </section>

                    <!-- Gráficos -->
                    <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <div class="bg-white shadow sm:rounded-lg p-6">
                            <h3 class="font-semibold mb-3">Ventas por día de la semana</h3>
                            <div style="height: 240px;"><Bar :data="barra(datos.porDiaSemana, 'total')" :options="opcionesBarra(formatoMoneda)" /></div>
                        </div>
                        <div class="bg-white shadow sm:rounded-lg p-6">
                            <h3 class="font-semibold mb-3">Ventas por hora del día</h3>
                            <div v-if="datos.porHora.length" style="height: 240px;"><Bar :data="barra(datos.porHora, 'total')" :options="opcionesBarra(formatoMoneda)" /></div>
                            <p v-else class="text-sm text-gray-500 py-16 text-center">Sin ventas en el período.</p>
                        </div>
                    </section>

                    <!-- Tablas -->
                    <section v-for="s in secciones" :key="s.id" class="bg-white shadow sm:rounded-lg p-6">
                        <h3 class="font-semibold">{{ s.titulo }}</h3>
                        <p v-if="s.nota" class="text-xs text-gray-500 mb-2">{{ s.nota }}</p>
                        <p v-if="!s.filas.length" class="text-sm text-gray-500 mt-2">Sin datos para este reporte. ✓</p>
                        <div v-else class="overflow-x-auto mt-2">
                            <table class="w-full text-sm">
                                <thead><tr class="bg-gray-100 text-gray-600 uppercase text-xs">
                                    <th v-for="c in s.columnas" :key="c.k" class="py-2 px-3" :class="c.f ? 'text-right' : 'text-left'">{{ c.t }}</th></tr></thead>
                                <tbody class="text-gray-700">
                                    <tr v-for="(f, i) in s.filas" :key="i" class="border-b border-gray-100 hover:bg-gray-50">
                                        <td v-for="c in s.columnas" :key="c.k" class="py-2 px-3" :class="c.f ? 'text-right tabular-nums whitespace-nowrap' : ''">
                                            <span :class="c.k === 'margenPct' && f[c.k] !== null && f[c.k] < 40 ? 'text-red-700 font-semibold' : ''">{{ celda(f[c.k], c.f) }}</span>
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot v-if="s.columnas.some((c) => c.total)">
                                    <tr class="font-bold bg-gray-50 text-gray-800">
                                        <td v-for="(c, idx) in s.columnas" :key="c.k" class="py-2 px-3" :class="c.f ? 'text-right tabular-nums' : ''">
                                            {{ idx === 0 ? 'Total' : c.total ? celda(s.filas.reduce((t, f) => t + aNumero(f[c.k]), 0), c.f) : '' }}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </section>
                </template>
                <p v-else-if="cargando" class="text-center text-gray-500 py-12">Cargando reportes...</p>
            </div>
        </div>
    </AppLayout>
</template>
