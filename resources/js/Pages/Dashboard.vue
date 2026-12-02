<script setup>
import { ref, computed, onMounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import KpiCard from '@/Components/KpiCard.vue';
import { Line, Bar } from 'vue-chartjs';
import {
    Chart as ChartJS, Title, Tooltip, Legend, LineElement, LinearScale, PointElement,
    CategoryScale, BarElement, Filler,
} from 'chart.js';
import { aNumero, formatoMoneda, formatoNumero, formatoFecha, textoCantidad } from '@/utils/formato';
import ExportarMenu from '@/Components/ExportarMenu.vue';

ChartJS.register(Title, Tooltip, Legend, LineElement, LinearScale, PointElement, CategoryScale, BarElement, Filler);

// Paleta de referencia (slot 1 de la paleta categórica validada) y tintas recesivas para ejes/rejilla.
const SERIE = '#257de0';
const SERIE_RELLENO = 'rgba(37, 125, 224, 0.12)';
const REJILLA = '#ececec';
const TEXTO_SECUNDARIO = '#666666';

const PERIODOS = [
    { valor: 'diario', etiqueta: 'Hoy' },
    { valor: 'semanal', etiqueta: 'Últimos 7 días' },
    { valor: 'mensual', etiqueta: 'Este mes' },
    { valor: 'anual', etiqueta: 'Este año' },
    { valor: 'personalizado', etiqueta: 'Personalizado' },
];

const periodo = ref('mensual');
const fechaInicio = ref('');
const fechaFin = ref('');
const datos = ref(null);
const cargando = ref(true);
const error = ref('');
let solicitudActual = 0;

const porcentaje = (v) => `${formatoNumero(v, 2)}%`;
const cadaDias = (v) => (Number(v) === 1 ? 'cada día' : `cada ${formatoNumero(v, 1)} días`);
const conSigno = (v) => `${v > 0 ? '+' : ''}${formatoNumero(v, 2)}%`;

const cargar = async () => {
    if (periodo.value === 'personalizado') {
        if (!fechaInicio.value || !fechaFin.value) {
            error.value = 'Elige la fecha de inicio y la fecha fin.';
            return;
        }
        if (fechaFin.value < fechaInicio.value) {
            error.value = 'La fecha fin debe ser igual o posterior a la fecha inicio.';
            return;
        }
    }

    // Si el usuario cambia el filtro dos veces seguidas, solo se aplica la última respuesta.
    const id = ++solicitudActual;
    cargando.value = true;
    error.value = '';

    const params = { periodo: periodo.value };
    if (periodo.value === 'personalizado') {
        params.fecha_inicio = fechaInicio.value;
        params.fecha_fin = fechaFin.value;
    }

    try {
        const { data } = await axios.get(route('api.kpi-data'), { params });
        if (id !== solicitudActual) return;
        datos.value = data;
        fechaInicio.value = data.rango.inicio;
        fechaFin.value = data.rango.fin;
    } catch (e) {
        if (id !== solicitudActual) return;
        const errores = e.response?.data?.errors;
        error.value = errores
            ? Object.values(errores).flat().join(' ')
            : 'No se pudieron cargar los indicadores. Revisa tu conexión e inténtalo de nuevo.';
    } finally {
        if (id === solicitudActual) cargando.value = false;
    }
};

const cambiarPeriodo = () => {
    if (periodo.value !== 'personalizado') cargar();
};

const cambiarFecha = () => {
    periodo.value = 'personalizado';
};

onMounted(cargar);

// ---- Datos derivados ----
const d = computed(() => datos.value ?? {});
const rango = computed(() => d.value.rango);
const ventas = computed(() => d.value.ventas ?? {});
const clientes = computed(() => d.value.clientes ?? {});
const inventario = computed(() => d.value.inventario ?? {});
const finanzas = computed(() => d.value.finanzas ?? {});
const eficiencia = computed(() => d.value.eficiencia ?? {});
const productosMasVendidos = computed(() => d.value.productosMasVendidos ?? []);
const estadosVentas = computed(() => d.value.estadosVentas ?? []);
const puntosSerie = computed(() => d.value.serie?.puntos ?? []);

const sistemaVacio = computed(() => datos.value && !d.value.resumen?.hayVentasRegistradas);
const periodoSinVentas = computed(() => datos.value && d.value.resumen?.hayVentasRegistradas && !ventas.value.cantidad);

const descripcionRango = computed(() => {
    if (!rango.value) return '';
    const { inicio, fin, inicioAnterior, finAnterior } = rango.value;
    const actual = inicio === fin ? formatoFecha(inicio) : `${formatoFecha(inicio)} – ${formatoFecha(fin)}`;
    return `${actual} · comparado con ${formatoFecha(inicioAnterior)} – ${formatoFecha(finAnterior)}`;
});

const pasosIniciales = computed(() => [
    { hecho: (d.value.resumen?.totalClientes ?? 0) > 0, texto: 'Registra tus clientes', ruta: 'clientes' },
    { hecho: (d.value.resumen?.totalProductos ?? 0) > 0, texto: 'Crea tus productos (con su receta de materia prima)', ruta: 'productos' },
    { hecho: false, texto: 'Registra tu primera venta', ruta: 'ventas.index' },
]);

// ---- Gráficos ----
const tooltipBase = {
    backgroundColor: '#191919',
    titleColor: '#efefef',
    bodyColor: '#efefef',
    padding: 10,
    cornerRadius: 6,
    displayColors: false,
};

const ejeComun = {
    grid: { color: REJILLA, drawTicks: false },
    border: { display: false },
    ticks: { color: TEXTO_SECUNDARIO, padding: 6 },
};

const serieData = computed(() => ({
    labels: puntosSerie.value.map((p) => p.etiqueta),
    datasets: [{
        label: 'Ventas',
        data: puntosSerie.value.map((p) => aNumero(p.total)),
        borderColor: SERIE,
        backgroundColor: SERIE_RELLENO,
        borderWidth: 2,
        fill: true,
        tension: 0.25,
        pointRadius: puntosSerie.value.length > 31 ? 0 : 3,
        pointHoverRadius: 5,
        pointHitRadius: 12,
    }],
}));

const serieOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: {
        legend: { display: false },
        tooltip: {
            ...tooltipBase,
            callbacks: {
                label: (ctx) => {
                    const punto = puntosSerie.value[ctx.dataIndex];
                    return [`Ventas: ${formatoMoneda(ctx.parsed.y)}`, `Transacciones: ${punto?.cantidad ?? 0}`];
                },
            },
        },
    },
    scales: {
        x: { ...ejeComun, grid: { display: false }, ticks: { ...ejeComun.ticks, maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } },
        y: { ...ejeComun, beginAtZero: true, ticks: { ...ejeComun.ticks, callback: (v) => formatoMoneda(v), maxTicksLimit: 6 } },
    },
}));

const barrasHorizontales = (formatoValor) => ({
    responsive: true,
    maintainAspectRatio: false,
    indexAxis: 'y',
    plugins: {
        legend: { display: false },
        tooltip: { ...tooltipBase, callbacks: { label: (ctx) => formatoValor(ctx.parsed.x) } },
    },
    scales: {
        x: { ...ejeComun, beginAtZero: true, ticks: { ...ejeComun.ticks, precision: 0, maxTicksLimit: 6 } },
        y: { ...ejeComun, grid: { display: false }, ticks: { ...ejeComun.ticks, color: '#191919' } },
    },
});

const estiloBarra = { backgroundColor: SERIE, borderRadius: 4, borderSkipped: 'start', maxBarThickness: 22 };

// Con 1-2 puntos una línea no muestra tendencia (un punto suelto); se usan barras.
const seriePocosPuntos = computed(() => puntosSerie.value.length < 3);
const serieBarData = computed(() => ({
    labels: serieData.value.labels,
    datasets: [{ label: 'Ventas', data: serieData.value.datasets[0].data, ...estiloBarra, maxBarThickness: 60 }],
}));

const topProductosData = computed(() => ({
    labels: productosMasVendidos.value.map((p) => p.nombre),
    datasets: [{ label: 'Unidades vendidas', data: productosMasVendidos.value.map((p) => p.cantidad), ...estiloBarra }],
}));
const topProductosOptions = barrasHorizontales((v) => `${formatoNumero(v, 0)} unidades`);

const estadosData = computed(() => ({
    labels: estadosVentas.value.map((e) => e.nombre),
    datasets: [{ label: 'Ventas', data: estadosVentas.value.map((e) => e.cantidad), ...estiloBarra }],
}));
const estadosOptions = barrasHorizontales((v) => `${formatoNumero(v, 0)} venta(s)`);

// ---- Exportar ----
const archivoKpi = computed(() => `kpis_${rango.value?.inicio ?? ''}_a_${rango.value?.fin ?? ''}`);
const hojasDatos = () => {
    if (!datos.value) return [];
    const r = rango.value;
    const periodo = `Período: ${formatoFecha(r.inicio)} – ${formatoFecha(r.fin)}`;
    const sd = 'Sin datos';
    const kpi = (categoria, indicador, valor, formato) => ({
        categoria, indicador, valor: { valor: valor ?? sd, formato: valor == null ? 'texto' : formato },
    });

    const resumen = [
        kpi('Ventas', 'Ventas totales', ventas.value.total, 'moneda'),
        kpi('Ventas', 'Número de ventas', ventas.value.cantidad, 'entero'),
        kpi('Ventas', 'Ticket promedio', ventas.value.ticketPromedio, 'moneda'),
        kpi('Ventas', 'Crecimiento vs. período anterior', ventas.value.crecimiento, 'porcentaje'),
        kpi('Clientes', 'Clientes activos', clientes.value.activos, 'entero'),
        kpi('Clientes', 'Clientes inactivos', clientes.value.inactivos, 'entero'),
        kpi('Clientes', 'Clientes nuevos', clientes.value.nuevos, 'entero'),
        kpi('Clientes', 'Frecuencia de compra (días)', clientes.value.frecuenciaCompraDias, 'numero'),
        kpi('Clientes', 'Retención de clientes', clientes.value.retencion, 'porcentaje'),
        kpi('Inventario', 'Valor del inventario (a costo)', inventario.value.valorInventario, 'moneda'),
        kpi('Inventario', '   · Productos terminados', inventario.value.valorProductos, 'moneda'),
        kpi('Inventario', '   · Materias primas', inventario.value.valorMaterias, 'moneda'),
        kpi('Inventario', 'Rotación de inventario', inventario.value.rotacion, 'numero'),
        kpi('Inventario', 'Días de inventario restante', inventario.value.diasInventarioRestante, 'numero'),
        kpi('Inventario', 'Alertas de stock bajo', inventario.value.alertasStockBajo, 'entero'),
        kpi('Inventario', 'Lotes vencidos o por vencer', inventario.value.alertasVencimiento?.length ?? 0, 'entero'),
        kpi('Finanzas', 'Ingresos brutos', finanzas.value.ingresosBrutos, 'moneda'),
        kpi('Finanzas', 'Costo de materia prima vendida', finanzas.value.costoMateriaPrima, 'moneda'),
        kpi('Finanzas', 'Ingresos netos', finanzas.value.ingresosNetos, 'moneda'),
        kpi('Finanzas', 'Margen de ganancia', finanzas.value.margen, 'porcentaje'),
        kpi('Finanzas', 'Gastos en materia prima', finanzas.value.gastosMateriaPrima, 'moneda'),
        kpi('Finanzas', 'Mano de obra y gastos por unidad vendida', finanzas.value.costoAdicional, 'moneda'),
        kpi('Finanzas', 'Gastos de operación', finanzas.value.gastosOperacion, 'moneda'),
        kpi('Finanzas', 'Utilidad operativa', finanzas.value.utilidadOperativa, 'moneda'),
        kpi('Finanzas', 'Margen operativo', finanzas.value.margenOperativo, 'porcentaje'),
        kpi('Finanzas', 'Cuentas por cobrar', finanzas.value.cuentasPorCobrar?.total ?? 0, 'moneda'),
        kpi('Finanzas', 'Saldo vencido', finanzas.value.cuentasPorCobrar?.vencido ?? 0, 'moneda'),
        kpi('Eficiencia', 'Tiempo de procesamiento de ventas (h)', eficiencia.value.tiempoProcesamientoHoras, 'numero'),
        kpi('Eficiencia', 'Tiempo de reposición (días)', eficiencia.value.tiempoReposicionDias, 'numero'),
        kpi('Eficiencia', 'Ventas por usuario', eficiencia.value.ventasPorUsuario, 'numero'),
    ];

    const hojas = [{
        nombre: 'KPIs',
        titulo: 'Chocolatería · Indicadores del negocio',
        subtitulo: periodo,
        sinFiltro: true,
        columnas: [
            { clave: 'categoria', titulo: 'Categoría', ancho: 18, agrupar: true },
            { clave: 'indicador', titulo: 'Indicador', ancho: 42 },
            { clave: 'valor', titulo: 'Valor', ancho: 22, alinear: 'right' },
        ],
        filas: resumen,
    }];

    if (puntosSerie.value.length) {
        hojas.push({
            nombre: 'Ventas por fecha',
            titulo: 'Chocolatería · Ventas por fecha',
            subtitulo: periodo,
            columnas: [
                { clave: 'fecha', titulo: 'Fecha', ancho: 18, alinear: 'center' },
                { clave: 'total', titulo: 'Ventas', formato: 'moneda', ancho: 18, total: true },
                { clave: 'cantidad', titulo: 'Transacciones', formato: 'entero', ancho: 16, total: true },
            ],
            filas: puntosSerie.value.map((p) => ({ fecha: p.etiqueta, total: aNumero(p.total), cantidad: aNumero(p.cantidad) })),
        });
    }
    if (productosMasVendidos.value.length) {
        hojas.push({
            nombre: 'Más vendidos',
            titulo: 'Chocolatería · Productos más vendidos',
            subtitulo: periodo,
            columnas: [
                { clave: 'producto', titulo: 'Producto', ancho: 38 },
                { clave: 'unidades', titulo: 'Unidades', formato: 'entero', ancho: 14, total: true },
                { clave: 'ingresos', titulo: 'Ingresos', formato: 'moneda', ancho: 18, total: true },
            ],
            filas: productosMasVendidos.value.map((p) => ({ producto: p.nombre, unidades: aNumero(p.cantidad), ingresos: aNumero(p.ingresos) })),
        });
    }
    if (estadosVentas.value.length) {
        hojas.push({
            nombre: 'Estados de ventas',
            titulo: 'Chocolatería · Ventas por estado',
            subtitulo: periodo,
            columnas: [
                { clave: 'estado', titulo: 'Estado', ancho: 22 },
                { clave: 'cantidad', titulo: 'Ventas', formato: 'entero', ancho: 14, total: true },
            ],
            filas: estadosVentas.value.map((e) => ({ estado: e.nombre, cantidad: aNumero(e.cantidad) })),
        });
    }
    return hojas;
};
</script>

<template>
    <AppLayout title="Dashboard">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Análisis de KPI y Métricas Financieras
            </h2>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <!-- Filtros: una sola fila sobre todos los gráficos -->
                <div class="bg-white shadow sm:rounded-lg p-4">
                    <div class="flex flex-wrap items-end gap-3">
                        <label class="text-sm text-gray-600">
                            Período
                            <select v-model="periodo" @change="cambiarPeriodo"
                                class="mt-1 block border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm">
                                <option v-for="p in PERIODOS" :key="p.valor" :value="p.valor">{{ p.etiqueta }}</option>
                            </select>
                        </label>
                        <label class="text-sm text-gray-600">
                            Desde
                            <input v-model="fechaInicio" type="date" @input="cambiarFecha"
                                class="mt-1 block border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
                        </label>
                        <label class="text-sm text-gray-600">
                            Hasta
                            <input v-model="fechaFin" type="date" :min="fechaInicio || undefined" @input="cambiarFecha"
                                class="mt-1 block border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
                        </label>
                        <button type="button" @click="cargar" :disabled="cargando"
                            class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 disabled:opacity-50 transition">
                            {{ cargando ? 'Cargando…' : 'Actualizar' }}
                        </button>
                        <div class="ml-auto"><ExportarMenu :hojas="hojasDatos" :archivo="archivoKpi" :disabled="!datos || cargando" etiqueta="Exportar" /></div>
                    </div>
                    <p v-if="descripcionRango" class="mt-2 text-xs text-gray-500">{{ descripcionRango }}</p>
                    <p v-if="error" class="mt-2 text-sm text-red-700" role="alert">
                        {{ error }}
                        <button v-if="!cargando" type="button" class="underline ml-1" @click="cargar">Reintentar</button>
                    </p>
                </div>

                <!-- Estado vacío: no hay ventas en todo el sistema -->
                <div v-if="sistemaVacio" class="bg-amber-50 border border-amber-200 rounded-lg p-5">
                    <h3 class="font-semibold text-amber-900">Aún no hay ventas registradas</h3>
                    <p class="text-sm text-amber-900 mt-1">Los indicadores se llenarán cuando registres ventas. Para empezar:</p>
                    <ol class="mt-3 space-y-1 text-sm">
                        <li v-for="(paso, i) in pasosIniciales" :key="i" class="flex items-center gap-2">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full text-xs font-bold"
                                :class="paso.hecho ? 'bg-green-600 text-white' : 'bg-amber-200 text-amber-900'">{{ paso.hecho ? '✓' : i + 1 }}</span>
                            <Link :href="route(paso.ruta)" class="text-indigo-700 underline" :class="{ 'line-through text-gray-500': paso.hecho }">{{ paso.texto }}</Link>
                        </li>
                    </ol>
                </div>
                <div v-else-if="periodoSinVentas && !cargando" class="bg-blue-50 border border-blue-200 rounded-lg p-4 text-sm text-blue-900">
                    No hay ventas válidas en este período. Prueba con <button type="button" class="underline" @click="periodo = 'anual'; cargar()">este año</button>
                    o elige otras fechas. (Las ventas canceladas o reembolsadas no se cuentan.)
                </div>

                <!-- Ventas -->
                <section class="bg-white shadow sm:rounded-lg p-6">
                    <h3 class="text-lg font-semibold mb-4">Ventas</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <KpiCard titulo="Ventas totales" :valor="ventas.total" :formato="formatoMoneda" :cargando="cargando"
                            :detalle="`${ventas.cantidad ?? 0} venta(s) en el período`" />
                        <KpiCard titulo="Crecimiento vs. período anterior" :valor="ventas.crecimiento" :formato="conSigno" :cargando="cargando"
                            :detalle="`Período anterior: ${formatoMoneda(ventas.totalAnterior)}`"
                            vacio="No hubo ventas en el período anterior para comparar" />
                        <KpiCard titulo="Ticket promedio" :valor="ventas.ticketPromedio" :formato="formatoMoneda" :cargando="cargando"
                            detalle="Total ÷ número de ventas" vacio="Sin ventas en el período" />
                        <KpiCard titulo="Ventas por usuario" :valor="eficiencia.ventasPorUsuario" :formato="(v) => formatoNumero(v, 2)" :cargando="cargando"
                            detalle="Promedio entre usuarios que vendieron" vacio="Sin ventas en el período" />
                    </div>

                    <div class="mt-6">
                        <h4 class="font-medium text-gray-700 mb-2">
                            Ventas {{ d.serie?.granularidad === 'mes' ? 'por mes' : 'por día' }}
                        </h4>
                        <div class="relative h-72">
                            <Bar v-if="puntosSerie.length && seriePocosPuntos" :data="serieBarData" :options="serieOptions" aria-label="Gráfico de ventas en el período" />
                            <Line v-else-if="puntosSerie.length" :data="serieData" :options="serieOptions" aria-label="Gráfico de ventas en el período" />
                            <div v-if="!cargando && !ventas.cantidad"
                                class="absolute inset-0 flex items-center justify-center text-sm text-gray-500 bg-white/70">
                                Sin ventas en el período seleccionado
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <div>
                            <h4 class="font-medium text-gray-700 mb-2">Productos más vendidos (unidades)</h4>
                            <div v-if="productosMasVendidos.length" class="h-56">
                                <Bar :data="topProductosData" :options="topProductosOptions" aria-label="Productos más vendidos" />
                            </div>
                            <p v-else class="h-56 flex items-center justify-center text-sm text-gray-500 border border-dashed rounded-md">
                                Sin productos vendidos en el período
                            </p>
                            <table v-if="productosMasVendidos.length" class="mt-3 w-full text-sm">
                                <thead>
                                    <tr class="text-left text-gray-500 border-b">
                                        <th class="py-1 font-medium">Producto</th>
                                        <th class="py-1 font-medium text-right">Unidades</th>
                                        <th class="py-1 font-medium text-right">Ingresos</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="p in productosMasVendidos" :key="p.nombre" class="border-b border-gray-100">
                                        <td class="py-1">{{ p.nombre }}</td>
                                        <td class="py-1 text-right tabular-nums">{{ p.cantidad }}</td>
                                        <td class="py-1 text-right tabular-nums">{{ formatoMoneda(p.ingresos) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div>
                            <h4 class="font-medium text-gray-700 mb-2">Ventas por estado (incluye canceladas)</h4>
                            <div v-if="estadosVentas.length" class="h-56">
                                <Bar :data="estadosData" :options="estadosOptions" aria-label="Ventas por estado" />
                            </div>
                            <p v-else class="h-56 flex items-center justify-center text-sm text-gray-500 border border-dashed rounded-md">
                                Sin ventas en el período
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Clientes -->
                <section class="bg-white shadow sm:rounded-lg p-6">
                    <h3 class="text-lg font-semibold mb-4">Clientes</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                        <KpiCard titulo="Clientes activos" :valor="clientes.activos" :cargando="cargando"
                            :detalle="clientes.total ? `${formatoNumero(clientes.activos / clientes.total * 100, 1)}% de ${clientes.total} clientes compró` : 'Compraron en el período'" />
                        <KpiCard titulo="Clientes inactivos" :valor="clientes.inactivos" :cargando="cargando"
                            detalle="Sin compras en el período" />
                        <KpiCard titulo="Clientes nuevos" :valor="clientes.nuevos" :cargando="cargando"
                            detalle="Registrados dentro del período" />
                        <KpiCard titulo="Frecuencia de compra" :valor="clientes.frecuenciaCompraDias" :formato="cadaDias" :cargando="cargando"
                            detalle="Promedio por cliente activo" vacio="Sin clientes activos en el período" />
                        <KpiCard titulo="Retención de clientes" :valor="clientes.retencion" :formato="porcentaje" :cargando="cargando"
                            detalle="Clientes anteriores que volvieron a comprar" vacio="No hay clientes con compras anteriores" />
                    </div>
                </section>

                <!-- Inventario -->
                <section class="bg-white shadow sm:rounded-lg p-6">
                    <h3 class="text-lg font-semibold mb-4">Inventario</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <KpiCard titulo="Valor del inventario (a costo)" :valor="inventario.valorInventario" :formato="formatoMoneda" :cargando="cargando"
                            :detalle="`Productos ${formatoMoneda(inventario.valorProductos)} + materias primas ${formatoMoneda(inventario.valorMaterias)}`" />
                        <KpiCard titulo="Rotación de inventario" :valor="inventario.rotacion" :formato="(v) => `${formatoNumero(v, 2)} veces`" :cargando="cargando"
                            detalle="Costo de lo vendido ÷ valor del inventario" vacio="No hay inventario valorizado" />
                        <KpiCard titulo="Días de inventario restante" :valor="inventario.diasInventarioRestante" :formato="(v) => `${formatoNumero(v, 0)} días`" :cargando="cargando"
                            detalle="Al ritmo de venta de los últimos 30 días" vacio="Sin ventas en los últimos 30 días" />
                        <KpiCard titulo="Lotes por vencer" :valor="inventario.alertasVencimiento?.length ?? 0" :cargando="cargando"
                            :alerta="(inventario.alertasVencimiento?.length ?? 0) > 0"
                            :detalle="(inventario.alertasVencimiento?.length ?? 0) ? 'Vencidos o que vencen en 14 días' : 'Ningún lote próximo a vencer'" />
                        <KpiCard titulo="Alertas de stock bajo" :valor="inventario.alertasStockBajo" :cargando="cargando"
                            :alerta="inventario.alertasStockBajo > 0"
                            :detalle="inventario.alertasStockBajo ? 'Productos o materias primas en o bajo su mínimo' : 'Todo el inventario sobre su mínimo'" />
                    </div>

                    <div v-if="inventario.alertasVencimiento?.length" class="mt-4 text-sm">
                        <h4 class="font-medium text-gray-700 mb-1">⏳ Lotes vencidos o por vencer
                            <Link :href="route('produccion.index')" class="ml-2 text-xs text-indigo-600 hover:underline">Ver producción y lotes</Link></h4>
                        <ul class="divide-y divide-gray-100 border rounded-md">
                            <li v-for="(l, i) in inventario.alertasVencimiento" :key="i" class="flex justify-between px-3 py-1.5">
                                <span>{{ l.nombre }} <span class="text-xs text-gray-400">({{ l.lote }})</span></span>
                                <span class="tabular-nums" :class="l.estado === 'vencido' ? 'text-red-700 font-semibold' : 'text-amber-700'">
                                    {{ textoCantidad(l.restante, l.unidad) }} · {{ l.estado === 'vencido' ? `vencido hace ${Math.abs(l.dias)} d` : `vence en ${l.dias} d (${formatoFecha(l.vence)})` }}
                                </span>
                            </li>
                        </ul>
                    </div>

                    <div v-if="inventario.alertasStockBajo" class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                        <div v-if="inventario.productosStockBajo?.length">
                            <h4 class="font-medium text-gray-700 mb-1">⚠ Productos con stock bajo</h4>
                            <ul class="divide-y divide-gray-100 border rounded-md">
                                <li v-for="p in inventario.productosStockBajo" :key="p.id" class="flex justify-between px-3 py-1.5">
                                    <Link :href="route('productos')" class="text-indigo-700 hover:underline">{{ p.nombre }}</Link>
                                    <span class="tabular-nums text-red-700">{{ p.cantidadDisponible }} / mín. {{ p.stock_minimo }}</span>
                                </li>
                            </ul>
                        </div>
                        <div v-if="inventario.materiasStockBajo?.length">
                            <h4 class="font-medium text-gray-700 mb-1">⚠ Materias primas con stock bajo</h4>
                            <ul class="divide-y divide-gray-100 border rounded-md">
                                <li v-for="m in inventario.materiasStockBajo" :key="m.id" class="flex justify-between px-3 py-1.5">
                                    <Link :href="route('materiasPrimas.index')" class="text-indigo-700 hover:underline">{{ m.nombre }}</Link>
                                    <span class="tabular-nums text-red-700">{{ formatoNumero(m.cantidadDisponible) }} / mín. {{ formatoNumero(m.stock_minimo) }} {{ m.unidadMedida }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </section>

                <!-- Meta del mes -->
                <section class="bg-white shadow sm:rounded-lg p-6">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-lg font-semibold">Meta de ventas del mes</h3>
                        <Link :href="route('metas.index')" class="text-sm text-indigo-600 hover:underline">{{ d.meta ? 'Ajustar metas' : 'Definir metas' }}</Link>
                    </div>
                    <div v-if="cargando && !datos" class="h-8 w-full rounded bg-gray-200 animate-pulse"></div>
                    <p v-else-if="!d.meta" class="text-sm text-gray-500">No hay una meta definida para este mes. Defínela para ver el avance y la proyección.</p>
                    <div v-else>
                        <div class="flex flex-wrap justify-between gap-2 text-sm text-gray-600 mb-1">
                            <span>{{ d.meta.mes }}: <strong class="text-gray-900">{{ formatoMoneda(d.meta.real) }}</strong> de {{ formatoMoneda(d.meta.meta) }}</span>
                            <span class="font-semibold" :class="d.meta.porcentaje >= 100 ? 'text-green-700' : 'text-gray-800'">{{ d.meta.porcentaje.toFixed(1) }}%</span>
                        </div>
                        <div class="h-3 rounded bg-gray-200 overflow-hidden">
                            <div class="h-3 rounded" :class="d.meta.porcentaje >= 100 ? 'bg-green-500' : d.meta.proyeccion >= d.meta.meta ? 'bg-blue-500' : 'bg-amber-400'"
                                :style="{ width: Math.min(100, d.meta.porcentaje) + '%' }"></div>
                        </div>
                        <p class="mt-2 text-sm text-gray-600">
                            <template v-if="d.meta.porcentaje >= 100">🎉 ¡Meta cumplida!</template>
                            <template v-else>
                                Faltan <strong>{{ formatoMoneda(d.meta.faltante) }}</strong> en {{ d.meta.diasRestantes }} día(s).
                                Al ritmo actual cerrarías en <strong :class="d.meta.proyeccion >= d.meta.meta ? 'text-green-700' : 'text-amber-700'">{{ formatoMoneda(d.meta.proyeccion) }}</strong>
                                ({{ d.meta.proyeccion >= d.meta.meta ? 'cumples la meta' : 'por debajo de la meta' }}).
                            </template>
                        </p>
                    </div>
                </section>

                <!-- Finanzas -->
                <section class="bg-white shadow sm:rounded-lg p-6">
                    <h3 class="text-lg font-semibold mb-4">Métricas financieras</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                        <KpiCard titulo="Ingresos brutos" :valor="finanzas.ingresosBrutos" :formato="formatoMoneda" :cargando="cargando"
                            detalle="Ventas válidas del período" />
                        <KpiCard titulo="Costo de materia prima" :valor="finanzas.costoMateriaPrima" :formato="formatoMoneda" :cargando="cargando"
                            detalle="Según la receta de lo vendido" />
                        <KpiCard titulo="Ingresos netos" :valor="finanzas.ingresosNetos" :formato="formatoMoneda" :cargando="cargando"
                            detalle="Ingresos brutos − costo de materia prima" />
                        <KpiCard titulo="Margen de ganancia" :valor="finanzas.margen" :formato="porcentaje" :cargando="cargando"
                            detalle="Ingresos netos ÷ ingresos brutos" vacio="Sin ingresos en el período" />
                        <KpiCard titulo="Gastos en materia prima" :valor="finanzas.gastosMateriaPrima" :formato="formatoMoneda" :cargando="cargando"
                            detalle="Compras registradas (sin ajustes)" />
                        <KpiCard titulo="Gastos de operación" :valor="finanzas.gastosOperacion" :formato="formatoMoneda" :cargando="cargando"
                            detalle="Alquiler, sueldos, servicios... (módulo Gastos)" />
                        <KpiCard titulo="Utilidad operativa" :valor="finanzas.utilidadOperativa" :formato="formatoMoneda" :cargando="cargando"
                            :alerta="(finanzas.utilidadOperativa ?? 0) < 0" detalle="Ingresos − materia prima − mano de obra − gastos" />
                        <KpiCard titulo="Margen operativo" :valor="finanzas.margenOperativo" :formato="porcentaje" :cargando="cargando"
                            detalle="Utilidad operativa ÷ ingresos" vacio="Sin ingresos en el período" />
                        <KpiCard titulo="Cuentas por cobrar" :valor="finanzas.cuentasPorCobrar?.total ?? 0" :formato="formatoMoneda" :cargando="cargando"
                            :detalle="`${finanzas.cuentasPorCobrar?.ventas ?? 0} venta(s) con saldo pendiente (a hoy)`" />
                        <KpiCard titulo="Saldo vencido" :valor="finanzas.cuentasPorCobrar?.vencido ?? 0" :formato="formatoMoneda" :cargando="cargando"
                            :alerta="(finanzas.cuentasPorCobrar?.vencido ?? 0) > 0" detalle="Créditos que ya pasaron su fecha de vencimiento" />
                    </div>
                    <p v-if="finanzas.productosSinReceta?.length && !cargando" class="mt-3 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-md px-3 py-2">
                        ⚠ Se vendieron productos sin receta ({{ finanzas.productosSinReceta.join(', ') }}). Su costo se cuenta como Q0, así que el margen sale más alto de lo real.
                        <Link :href="route('productos')" class="underline">Agregar receta</Link>
                    </p>
                </section>

                <!-- Eficiencia -->
                <section class="bg-white shadow sm:rounded-lg p-6">
                    <h3 class="text-lg font-semibold mb-4">Eficiencia operativa</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <KpiCard titulo="Tiempo promedio hasta completar una venta" :valor="eficiencia.tiempoProcesamientoHoras" :formato="(v) => `${formatoNumero(v, 1)} horas`" :cargando="cargando"
                            detalle="Desde que se registra hasta que pasa a Completada" vacio="Ninguna venta del período está Completada" />
                        <KpiCard titulo="Tiempo de reposición de materia prima" :valor="eficiencia.tiempoReposicionDias" :formato="cadaDias" :cargando="cargando"
                            detalle="Días promedio entre compras de la misma materia prima" vacio="Se necesitan al menos 2 compras de la misma materia prima en el período" />
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
