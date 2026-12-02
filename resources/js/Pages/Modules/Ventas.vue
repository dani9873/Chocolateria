<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, router, Link } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import JetDialogModal from '@/Components/DialogModal.vue';
import JetSecondaryButton from '@/Components/SecondaryButton.vue';
import JetInputLabel from '@/Components/InputLabel.vue';
import JetInputError from '@/Components/InputError.vue';
import Paginacion from '@/Components/Paginacion.vue';
import { Line } from 'vue-chartjs';
import { Chart as ChartJS, Title, Tooltip, Legend, LineElement, LinearScale, PointElement, CategoryScale, Filler } from 'chart.js';
import { useTabla } from '@/utils/useTabla';
import { aNumero, formatoMoneda, formatoFecha, formatoFechaHora, fechaEnRango, hoyISO, descargarLibro } from '@/utils/formato';

ChartJS.register(Title, Tooltip, Legend, LineElement, LinearScale, PointElement, CategoryScale, Filler);

const props = defineProps({
    ventas: { type: Array, default: () => [] },
    clientes: { type: Array, default: () => [] },
    productos: { type: Array, default: () => [] },
    estados: { type: Array, default: () => [] },
    estadosAnulados: { type: Array, default: () => ['Cancelada', 'Reembolsada'] },
    ventasPorMes: { type: Array, default: () => [] },
});

const showModal = ref(false);
const isViewMode = ref(false);
const editingVenta = ref(null);
const search = ref('');
const selectedCliente = ref('');
const selectedEstado = ref('');
const fechaInicio = ref('');
const fechaFin = ref('');

const columnas = [
    { clave: 'fecha', etiqueta: 'Fecha' },
    { clave: 'cliente', etiqueta: 'Cliente' },
    { clave: 'productos', etiqueta: 'Productos' },
    { clave: 'total', etiqueta: 'Total' },
    { clave: 'estado', etiqueta: 'Estado' },
];

const estadoDe = (venta) => venta.estados?.[0] ?? null;
const esAnulada = (venta) => props.estadosAnulados.includes(estadoDe(venta)?.nombre);

const colorEstado = (nombre) => ({
    Pendiente: 'bg-yellow-100 text-yellow-800',
    Procesando: 'bg-blue-100 text-blue-800',
    Completada: 'bg-green-100 text-green-800',
    Cancelada: 'bg-red-100 text-red-800',
    Reembolsada: 'bg-gray-200 text-gray-700',
}[nombre] ?? 'bg-gray-100 text-gray-700');

const resumenProductos = (venta) =>
    (venta.productos ?? []).map((p) => `${p.pivot.cantidad} × ${p.nombre}`).join(', ');

const estadoInicial = () => props.estados.find((e) => e.nombre === 'Pendiente')?.id ?? props.estados[0]?.id ?? '';

const form = useForm({
    id: null,
    fecha: hoyISO(),
    cliente_id: '',
    productos: [{ id: '', cantidad: 1 }],
    estado: estadoInicial(),
});

const filteredVentas = computed(() => {
    const texto = search.value.trim().toLowerCase();
    return props.ventas.filter((v) =>
        (!texto ||
            v.cliente?.nombre?.toLowerCase().includes(texto) ||
            v.productos?.some((p) => p.nombre.toLowerCase().includes(texto))) &&
        (!selectedCliente.value || v.cliente_id === selectedCliente.value) &&
        (!selectedEstado.value || estadoDe(v)?.id === selectedEstado.value) &&
        fechaEnRango(v.fecha, fechaInicio.value, fechaFin.value)
    );
});

const tabla = useTabla(filteredVentas, {
    orden: 'fecha',
    direccion: 'desc',
    porPagina: 10,
    columnas: {
        cliente: (v) => v.cliente?.nombre,
        productos: resumenProductos,
        estado: (v) => estadoDe(v)?.nombre,
    },
});
watch([search, selectedCliente, selectedEstado, fechaInicio, fechaFin], tabla.reiniciarPagina);

const totalFiltrado = computed(() =>
    filteredVentas.value.filter((v) => !esAnulada(v)).reduce((s, v) => s + aNumero(v.total), 0)
);

// ---- Formulario ----
const productoPorId = (id) => props.productos.find((p) => p.id === id);

/** Stock que puede usar esta venta: el disponible + lo que la venta editada ya tenía apartado. */
const stockDisponible = (productoId) => {
    const producto = productoPorId(productoId);
    if (!producto) return 0;
    let apartado = 0;
    if (editingVenta.value && !esAnulada(editingVenta.value)) {
        apartado = editingVenta.value.productos.find((p) => p.id === productoId)?.pivot.cantidad ?? 0;
    }
    return producto.cantidadDisponible + apartado;
};

const cantidadPedida = (productoId) =>
    form.productos.filter((l) => l.id === productoId).reduce((s, l) => s + aNumero(l.cantidad), 0);

const estadoFormAnulado = computed(() =>
    props.estadosAnulados.includes(props.estados.find((e) => e.id === form.estado)?.nombre)
);

const lineaSinStock = (linea) =>
    !estadoFormAnulado.value && linea.id && cantidadPedida(linea.id) > stockDisponible(linea.id);

const subtotal = (linea) => aNumero(productoPorId(linea.id)?.precio) * aNumero(linea.cantidad);
const totalFormulario = computed(() => form.productos.reduce((s, l) => s + subtotal(l), 0));

const erroresProductos = computed(() =>
    Object.entries(form.errors)
        .filter(([campo]) => campo === 'productos' || campo.startsWith('productos.'))
        .map(([, mensaje]) => mensaje)
);

const openModal = (venta = null, viewMode = false) => {
    isViewMode.value = viewMode;
    form.clearErrors();
    if (venta) {
        editingVenta.value = venta;
        form.id = venta.id;
        form.fecha = String(venta.fecha).slice(0, 10);
        form.cliente_id = venta.cliente_id;
        form.productos = venta.productos.map((p) => ({ id: p.id, cantidad: p.pivot.cantidad }));
        form.estado = estadoDe(venta)?.id ?? estadoInicial();
    } else {
        editingVenta.value = null;
        form.reset();
        form.fecha = hoyISO();
        form.productos = [{ id: '', cantidad: 1 }];
        form.estado = estadoInicial();
    }
    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
    form.reset();
    form.clearErrors();
    editingVenta.value = null;
};

const submitForm = () => {
    const opciones = { preserveScroll: true, onSuccess: () => closeModal() };
    if (form.id) {
        form.put(route('ventas.update', form.id), opciones);
    } else {
        form.post(route('ventas.store'), opciones);
    }
};

const addProducto = () => form.productos.push({ id: '', cantidad: 1 });
const removeProducto = (index) => {
    if (form.productos.length > 1) form.productos.splice(index, 1);
};

const deleteVenta = (venta) => {
    const aviso = esAnulada(venta) ? '' : ' Los productos se devolverán al inventario.';
    if (confirm(`¿Eliminar la venta del ${formatoFecha(venta.fecha)} a ${venta.cliente?.nombre ?? 'cliente'}?${aviso}`)) {
        router.delete(route('ventas.destroy', venta.id), { preserveScroll: true });
    }
};

const cambiandoEstado = ref(null);
const cambiarEstado = async (venta, estadoId) => {
    cambiandoEstado.value = venta.id;
    try {
        await axios.put(route('ventas.updateEstado', venta.id), { estado: estadoId });
        router.reload({ only: ['ventas', 'productos', 'ventasPorMes'], preserveScroll: true });
    } catch (error) {
        alert(error.response?.data?.error ?? 'No se pudo cambiar el estado de la venta.');
        router.reload({ only: ['ventas'], preserveScroll: true });
    } finally {
        cambiandoEstado.value = null;
    }
};

const exportVentas = () => {
    descargarLibro([{
        nombre: 'Ventas',
        titulo: 'Chocolatería · Registro de ventas',
        columnas: [
            { clave: 'fecha', titulo: 'Fecha', ancho: 14, alinear: 'center' },
            { clave: 'cliente', titulo: 'Cliente', ancho: 30 },
            { clave: 'productos', titulo: 'Productos', ancho: 52 },
            { clave: 'total', titulo: 'Total', formato: 'moneda', ancho: 16 },
            { clave: 'estado', titulo: 'Estado', ancho: 16, alinear: 'center' },
            { clave: 'usuario', titulo: 'Registrada por', ancho: 22 },
        ],
        filas: tabla.ordenadas.value.map((v) => ({
            fecha: formatoFecha(v.fecha),
            cliente: v.cliente?.nombre ?? '',
            productos: resumenProductos(v),
            total: aNumero(v.total),
            estado: estadoDe(v)?.nombre ?? 'Sin estado',
            usuario: v.usuario?.name ?? '',
        })),
    }], 'ventas.xlsx');
};

// ---- Gráfico ----
const hayVentasEnGrafico = computed(() => props.ventasPorMes.some((m) => aNumero(m.total) > 0));

const chartData = computed(() => ({
    labels: props.ventasPorMes.map((m) => m.etiqueta),
    datasets: [{
        label: 'Ventas (Q)',
        data: props.ventasPorMes.map((m) => aNumero(m.total)),
        fill: true,
        borderColor: '#257de0',
        backgroundColor: 'rgba(37, 125, 224, 0.12)',
        tension: 0.25,
    }],
}));

const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: { callbacks: { label: (ctx) => formatoMoneda(ctx.parsed.y) } },
    },
    scales: { y: { beginAtZero: true, ticks: { callback: (v) => formatoMoneda(v) } } },
};
</script>

<template>
    <AppLayout title="Gestión de Ventas">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Gestión de Ventas
            </h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                    <div class="mb-4 flex justify-between">
                        <button type="button" @click="openModal()"
                            class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition">
                            Agregar Venta
                        </button>
                        <button type="button" @click="exportVentas" :disabled="!filteredVentas.length"
                            class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:text-gray-500 focus:outline-none focus:border-blue-300 focus:ring focus:ring-blue-200 active:text-gray-800 active:bg-gray-50 disabled:opacity-25 transition">
                            Exportar Ventas
                        </button>
                    </div>

                    <div class="mb-4 grid grid-cols-1 md:grid-cols-5 gap-4">
                        <input v-model="search" type="text" placeholder="Buscar cliente o producto..."
                            class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
                        <select v-model="selectedCliente"
                            class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm">
                            <option value="">Todos los clientes</option>
                            <option v-for="cliente in clientes" :key="cliente.id" :value="cliente.id">
                                {{ cliente.nombre }}
                            </option>
                        </select>
                        <select v-model="selectedEstado"
                            class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm">
                            <option value="">Todos los estados</option>
                            <option v-for="estado in estados" :key="estado.id" :value="estado.id">
                                {{ estado.nombre }}
                            </option>
                        </select>
                        <input v-model="fechaInicio" type="date" title="Desde"
                            class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
                        <input v-model="fechaFin" type="date" title="Hasta" :min="fechaInicio || undefined"
                            class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-100 text-gray-600 uppercase text-sm leading-normal">
                                    <th v-for="col in columnas" :key="col.clave" @click="tabla.changeSort(col.clave)"
                                        class="py-3 px-6 text-left cursor-pointer select-none">
                                        {{ col.etiqueta }}
                                        <span v-if="tabla.sortColumn.value === col.clave">
                                            {{ tabla.sortDirection.value === 'asc' ? '▲' : '▼' }}
                                        </span>
                                    </th>
                                    <th class="py-3 px-6 text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="text-gray-600 text-sm font-light">
                                <tr v-if="!tabla.paginadas.value.length">
                                    <td :colspan="columnas.length + 1" class="py-8 text-center text-gray-500">
                                        <template v-if="ventas.length">Ninguna venta coincide con los filtros.</template>
                                        <template v-else-if="!clientes.length || !productos.length">
                                            Para registrar ventas primero necesitas
                                            <Link v-if="!clientes.length" :href="route('clientes')" class="text-indigo-600 underline">clientes</Link>
                                            <span v-if="!clientes.length && !productos.length"> y </span>
                                            <Link v-if="!productos.length" :href="route('productos')" class="text-indigo-600 underline">productos</Link>.
                                        </template>
                                        <template v-else>Aún no hay ventas. Usa "Agregar Venta" para registrar la primera.</template>
                                    </td>
                                </tr>
                                <tr v-for="venta in tabla.paginadas.value" :key="venta.id"
                                    class="border-b border-gray-200 hover:bg-gray-100"
                                    :class="{ 'opacity-60': esAnulada(venta) }">
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ formatoFecha(venta.fecha) }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ venta.cliente?.nombre ?? 'N/A' }}</td>
                                    <td class="py-3 px-6 text-left max-w-xs truncate" :title="resumenProductos(venta)">{{ resumenProductos(venta) || '—' }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap" :class="{ 'line-through': esAnulada(venta) }">{{ formatoMoneda(venta.total) }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">
                                        <select :value="estadoDe(venta)?.id ?? ''" :disabled="cambiandoEstado === venta.id"
                                            @change="cambiarEstado(venta, Number($event.target.value))"
                                            class="text-xs font-semibold rounded-full border-0 py-1 pl-3 pr-8 focus:ring-2 focus:ring-indigo-300"
                                            :class="colorEstado(estadoDe(venta)?.nombre)" title="Cambiar estado">
                                            <option v-if="!estadoDe(venta)" value="" disabled>Sin estado</option>
                                            <option v-for="estado in estados" :key="estado.id" :value="estado.id">{{ estado.nombre }}</option>
                                        </select>
                                    </td>
                                    <td class="py-3 px-6 text-center">
                                        <div class="flex item-center justify-center">
                                            <button type="button" title="Ver" @click="openModal(venta, true)"
                                                class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                </svg>
                                            </button>
                                            <button type="button" title="Editar" @click="openModal(venta)"
                                                class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                                </svg>
                                            </button>
                                            <button type="button" title="Eliminar" @click="deleteVenta(venta)"
                                                class="w-4 mr-2 transform hover:text-red-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot v-if="filteredVentas.length">
                                <tr class="text-sm text-gray-700">
                                    <td colspan="3" class="py-3 px-6 text-right font-semibold">Total (sin canceladas/reembolsadas):</td>
                                    <td class="py-3 px-6 font-bold">{{ formatoMoneda(totalFiltrado) }}</td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <Paginacion :pagina="tabla.currentPage.value" :total="tabla.totalPages.value"
                        :registros="filteredVentas.length" @cambiar="tabla.irAPagina" />

                    <div class="mt-8">
                        <h3 class="text-lg font-semibold mb-4">Ventas de los últimos 12 meses</h3>
                        <div class="relative" style="height: 300px;">
                            <Line :data="chartData" :options="chartOptions" />
                            <div v-if="!hayVentasEnGrafico"
                                class="absolute inset-0 flex items-center justify-center bg-white/80 text-gray-500 text-sm">
                                No hay ventas válidas en los últimos 12 meses.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <JetDialogModal :show="showModal" @close="closeModal" max-width="3xl">
            <template #title>
                {{ isViewMode ? "Ver Venta" : form.id ? "Editar Venta" : "Agregar Venta" }}
            </template>

            <template #content>
                <form @submit.prevent="submitForm">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
                        <div>
                            <JetInputLabel for="fecha" value="Fecha *" />
                            <input id="fecha" v-model="form.fecha" type="date"
                                class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                                :disabled="isViewMode" required />
                            <JetInputError :message="form.errors.fecha" class="mt-2" />
                        </div>
                        <div>
                            <JetInputLabel for="cliente" value="Cliente *" />
                            <select id="cliente" v-model="form.cliente_id"
                                class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                                :disabled="isViewMode" required>
                                <option value="" disabled>Selecciona un cliente</option>
                                <option v-for="cliente in clientes" :key="cliente.id" :value="cliente.id">
                                    {{ cliente.nombre }}
                                </option>
                            </select>
                            <JetInputError :message="form.errors.cliente_id" class="mt-2" />
                        </div>
                        <div>
                            <JetInputLabel for="estado" value="Estado *" />
                            <select id="estado" v-model="form.estado"
                                class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                                :disabled="isViewMode" required>
                                <option v-for="estado in estados" :key="estado.id" :value="estado.id">
                                    {{ estado.nombre }}
                                </option>
                            </select>
                            <JetInputError :message="form.errors.estado" class="mt-2" />
                        </div>
                    </div>
                    <p v-if="estadoFormAnulado" class="mb-4 text-xs text-amber-700">
                        Las ventas canceladas o reembolsadas no descuentan inventario ni cuentan en el dashboard.
                    </p>

                    <div class="mb-4">
                        <JetInputLabel value="Productos *" />
                        <div class="hidden sm:grid grid-cols-12 gap-2 mt-2 text-xs text-gray-500 uppercase">
                            <span class="col-span-5">Producto</span>
                            <span class="col-span-2">Cantidad</span>
                            <span class="col-span-2 text-right">Precio</span>
                            <span class="col-span-2 text-right">Subtotal</span>
                        </div>
                        <div v-for="(linea, index) in form.productos" :key="index" class="grid grid-cols-12 gap-2 items-center mt-2">
                            <select v-model="linea.id"
                                class="col-span-12 sm:col-span-5 border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm text-sm"
                                :class="{ 'border-red-500': lineaSinStock(linea) }"
                                :disabled="isViewMode" required>
                                <option value="" disabled>Selecciona un producto</option>
                                <option v-for="p in productos" :key="p.id" :value="p.id" :disabled="!isViewMode && stockDisponible(p.id) <= 0 && linea.id !== p.id">
                                    {{ p.nombre }} (stock: {{ stockDisponible(p.id) }})
                                </option>
                            </select>
                            <input v-model.number="linea.cantidad" type="number" min="1" step="1"
                                class="col-span-4 sm:col-span-2 border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm text-sm"
                                :class="{ 'border-red-500': lineaSinStock(linea) }"
                                :disabled="isViewMode" required />
                            <span class="col-span-3 sm:col-span-2 text-right text-sm">{{ linea.id ? formatoMoneda(productoPorId(linea.id)?.precio) : '—' }}</span>
                            <span class="col-span-3 sm:col-span-2 text-right text-sm font-semibold">{{ formatoMoneda(subtotal(linea)) }}</span>
                            <button v-if="!isViewMode" type="button" @click="removeProducto(index)" :disabled="form.productos.length === 1"
                                class="col-span-2 sm:col-span-1 text-red-600 hover:text-red-900 disabled:opacity-30 text-sm" title="Quitar línea">
                                ✕
                            </button>
                            <p v-if="lineaSinStock(linea)" class="col-span-12 text-xs text-red-600">
                                Solo hay {{ stockDisponible(linea.id) }} disponible(s).
                            </p>
                        </div>
                        <button v-if="!isViewMode" type="button" @click="addProducto" class="mt-2 text-sm text-indigo-600 hover:text-indigo-900">
                            + Agregar producto
                        </button>
                        <JetInputError v-for="(mensaje, i) in erroresProductos" :key="i" :message="mensaje" class="mt-2" />
                        <div class="mt-4 flex justify-end text-lg font-bold">
                            Total: {{ formatoMoneda(isViewMode && editingVenta ? editingVenta.total : totalFormulario) }}
                        </div>
                        <p v-if="!isViewMode && form.id" class="text-right text-xs text-gray-500">El total se recalcula con los precios actuales de los productos.</p>
                    </div>

                    <div v-if="editingVenta" class="mb-4 text-sm text-gray-600">
                        <p><strong>Registrada por:</strong> {{ editingVenta.usuario?.name ?? '—' }}</p>
                        <p><strong>Fecha de creación:</strong> {{ formatoFechaHora(editingVenta.created_at) }}</p>
                        <p><strong>Última actualización:</strong> {{ formatoFechaHora(editingVenta.updated_at) }}</p>
                    </div>
                </form>
            </template>

            <template #footer>
                <JetSecondaryButton @click="closeModal">
                    {{ isViewMode ? 'Cerrar' : 'Cancelar' }}
                </JetSecondaryButton>

                <button v-if="!isViewMode" type="button"
                    class="ml-3 inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition"
                    :disabled="form.processing" @click="submitForm">
                    {{ form.id ? "Actualizar" : "Guardar" }}
                </button>
            </template>
        </JetDialogModal>
    </AppLayout>
</template>
