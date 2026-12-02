<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, router, usePage, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import JetDialogModal from '@/Components/DialogModal.vue';
import JetSecondaryButton from '@/Components/SecondaryButton.vue';
import JetInputLabel from '@/Components/InputLabel.vue';
import JetInputError from '@/Components/InputError.vue';
import Paginacion from '@/Components/Paginacion.vue';
import ExportarMenu from '@/Components/ExportarMenu.vue';
import { Bar } from 'vue-chartjs';
import { Chart as ChartJS, Title, Tooltip, Legend, BarElement, LinearScale, CategoryScale } from 'chart.js';
import { useTabla } from '@/utils/useTabla';
import { aNumero, formatoMoneda, formatoNumero, formatoFecha, formatoFechaHora, fechaEnRango, hoyISO } from '@/utils/formato';

ChartJS.register(Title, Tooltip, Legend, BarElement, LinearScale, CategoryScale);

const props = defineProps({
  compras: { type: Array, default: () => [] },
  materiasPrimas: { type: Array, default: () => [] },
  usuarios: { type: Array, default: () => [] },
  categorias: { type: Array, default: () => [] },
  proveedores: { type: Array, default: () => [] },
});

const page = usePage();
const usuarioActualId = computed(() => page.props.auth?.user?.id ?? '');

const showModal = ref(false);
const isViewMode = ref(false);
const editingCompra = ref(null);
const search = ref('');
const selectedUsuario = ref('');
const selectedCategoria = ref('');
const selectedTipoTransaccion = ref('');
const fechaInicio = ref('');
const fechaFin = ref('');

const columnas = [
  { clave: 'fecha', etiqueta: 'Fecha' },
  { clave: 'tipoTransaccion', etiqueta: 'Tipo' },
  { clave: 'materia', etiqueta: 'Materia prima' },
  { clave: 'cantidad', etiqueta: 'Cantidad' },
  { clave: 'monto', etiqueta: 'Monto' },
  { clave: 'categoria', etiqueta: 'Categoría' },
  { clave: 'proveedor', etiqueta: 'Proveedor' },
  { clave: 'usuario', etiqueta: 'Usuario' },
];

const form = useForm({
  id: null,
  tipoTransaccion: 'compra',
  monto: '',
  descripcion: '',
  fecha: hoyISO(),
  categoria: 'Materia prima',
  usuario_id: '',
  materia_prima_id: '',
  cantidad: '',
  proveedor_id: '',
  fecha_vencimiento: '',
});

const filteredCompras = computed(() => {
  const texto = search.value.trim().toLowerCase();
  return props.compras.filter((c) =>
    (!texto ||
      c.descripcion?.toLowerCase().includes(texto) ||
      c.materia_prima?.nombre?.toLowerCase().includes(texto) ||
      c.usuario?.name?.toLowerCase().includes(texto)) &&
    (!selectedUsuario.value || c.usuario_id === selectedUsuario.value) &&
    (!selectedCategoria.value || c.categoria === selectedCategoria.value) &&
    (!selectedTipoTransaccion.value || c.tipoTransaccion === selectedTipoTransaccion.value) &&
    fechaEnRango(c.fecha, fechaInicio.value, fechaFin.value)
  );
});

const tabla = useTabla(filteredCompras, {
  orden: 'fecha',
  direccion: 'desc',
  columnas: {
    materia: (c) => c.materia_prima?.nombre,
    usuario: (c) => c.usuario?.name,
  },
});
watch([search, selectedUsuario, selectedCategoria, selectedTipoTransaccion, fechaInicio, fechaFin], tabla.reiniciarPagina);

const totalCompras = computed(() =>
  filteredCompras.value.filter((c) => c.tipoTransaccion === 'compra').reduce((s, c) => s + aNumero(c.monto), 0)
);

const materiaSeleccionada = computed(() => props.materiasPrimas.find((mp) => mp.id === form.materia_prima_id));
const montoSugerido = computed(() =>
  materiaSeleccionada.value ? Math.abs(aNumero(form.cantidad)) * aNumero(materiaSeleccionada.value.costoUnitario) : 0
);

const openModal = (compra = null, viewMode = false) => {
  isViewMode.value = viewMode;
  form.clearErrors();
  if (compra) {
    editingCompra.value = compra;
    form.id = compra.id;
    form.tipoTransaccion = compra.tipoTransaccion;
    form.monto = compra.monto;
    form.descripcion = compra.descripcion;
    form.fecha = String(compra.fecha).slice(0, 10);
    form.categoria = compra.categoria;
    form.usuario_id = compra.usuario_id;
    form.materia_prima_id = compra.materia_prima_id;
    form.cantidad = compra.cantidad;
    form.proveedor_id = compra.proveedor_id ?? '';
    form.fecha_vencimiento = compra.fecha_vencimiento ? String(compra.fecha_vencimiento).slice(0, 10) : '';
  } else {
    editingCompra.value = null;
    form.reset();
    form.fecha = hoyISO();
    form.usuario_id = usuarioActualId.value;
  }
  showModal.value = true;
};

const closeModal = () => {
  showModal.value = false;
  form.reset();
  form.clearErrors();
  editingCompra.value = null;
};

const submitForm = () => {
  const opciones = { preserveScroll: true, onSuccess: () => closeModal() };
  form.transform((d) => ({ ...d, proveedor_id: d.proveedor_id || null, fecha_vencimiento: d.fecha_vencimiento || null }));
  if (form.id) {
    form.put(route('compras.update', form.id), opciones);
  } else {
    form.post(route('compras.store'), opciones);
  }
};

const deleteCompra = (compra) => {
  const unidad = compra.materia_prima?.unidadMedida ?? '';
  if (confirm(`¿Eliminar este registro? Se revertirán ${formatoNumero(compra.cantidad)} ${unidad} de ${compra.materia_prima?.nombre ?? 'la materia prima'} en el inventario.`)) {
    router.delete(route('compras.destroy', compra.id), { preserveScroll: true });
  }
};

const hojasCompras = () => ([{
    nombre: 'Compras',
    titulo: 'Chocolatería · Compras e inventario de materia prima',
    columnas: [
      { clave: 'fecha', titulo: 'Fecha', ancho: 14, alinear: 'center' },
      { clave: 'tipo', titulo: 'Tipo', ancho: 12, alinear: 'center' },
      { clave: 'materia', titulo: 'Materia prima', ancho: 28 },
      { clave: 'cantidad', titulo: 'Cantidad', formato: 'numero', ancho: 12 },
      { clave: 'unidad', titulo: 'Unidad', ancho: 10, alinear: 'center' },
      { clave: 'monto', titulo: 'Monto', formato: 'moneda', ancho: 16, total: true },
      { clave: 'categoria', titulo: 'Categoría', ancho: 18 },
      { clave: 'proveedor', titulo: 'Proveedor', ancho: 26 },
      { clave: 'descripcion', titulo: 'Descripción', ancho: 44 },
      { clave: 'usuario', titulo: 'Usuario', ancho: 20 },
    ],
    filas: tabla.ordenadas.value.map((c) => ({
      fecha: formatoFecha(c.fecha),
      tipo: c.tipoTransaccion,
      materia: c.materia_prima?.nombre ?? '',
      cantidad: aNumero(c.cantidad),
      unidad: c.materia_prima?.unidadMedida ?? '',
      monto: aNumero(c.monto),
      categoria: c.categoria,
      proveedor: c.proveedor?.nombre ?? '',
      descripcion: c.descripcion,
      usuario: c.usuario?.name ?? '',
    })),
  }]);

// Gráfico: solo compras reales (los ajustes no son gasto), agrupadas por año-mes en orden cronológico.
const comprasPorMes = computed(() => {
  const meses = {};
  filteredCompras.value
    .filter((c) => c.tipoTransaccion === 'compra')
    .forEach((c) => {
      const clave = String(c.fecha).slice(0, 7);
      meses[clave] = (meses[clave] ?? 0) + aNumero(c.monto);
    });
  return Object.keys(meses).sort().map((clave) => {
    const [a, m] = clave.split('-');
    const etiqueta = new Date(Number(a), Number(m) - 1, 1).toLocaleDateString('es-GT', { month: 'short', year: 'numeric' });
    return { etiqueta, total: meses[clave] };
  });
});

const chartData = computed(() => ({
  labels: comprasPorMes.value.map((m) => m.etiqueta),
  datasets: [{
    label: 'Compras (Q)',
    data: comprasPorMes.value.map((m) => Number(m.total.toFixed(2))),
    backgroundColor: '#257de0',
    borderRadius: 4,
    borderSkipped: 'start',
    maxBarThickness: 40,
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
  <AppLayout title="Gestión de Compras">
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        Gestión de Compras
      </h2>
    </template>

    <div class="py-12">
      <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
          <div class="mb-4 flex justify-between">
            <button type="button" @click="openModal()" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition">
              Agregar Compra
            </button>
            <ExportarMenu :hojas="hojasCompras" archivo="compras" :disabled="!filteredCompras.length" />
          </div>

          <div class="mb-4 grid grid-cols-1 md:grid-cols-3 gap-4">
            <input v-model="search" type="text" placeholder="Buscar materia prima, descripción o usuario..." class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
            <select v-model="selectedUsuario" class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm">
              <option value="">Todos los usuarios</option>
              <option v-for="usuario in usuarios" :key="usuario.id" :value="usuario.id">
                {{ usuario.name }}
              </option>
            </select>
            <select v-model="selectedCategoria" class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm">
              <option value="">Todas las categorías</option>
              <option v-for="categoria in categorias" :key="categoria" :value="categoria">
                {{ categoria }}
              </option>
            </select>
            <select v-model="selectedTipoTransaccion" class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm">
              <option value="">Compras y ajustes</option>
              <option value="compra">Solo compras</option>
              <option value="ajuste">Solo ajustes</option>
            </select>
            <input v-model="fechaInicio" type="date" title="Desde" class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
            <input v-model="fechaFin" type="date" title="Hasta" :min="fechaInicio || undefined" class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
          </div>

          <div class="overflow-x-auto">
            <table class="w-full">
              <thead>
                <tr class="bg-gray-100 text-gray-600 uppercase text-sm leading-normal">
                  <th v-for="col in columnas" :key="col.clave" @click="tabla.changeSort(col.clave)" class="py-3 px-6 text-left cursor-pointer select-none">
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
                    <template v-if="compras.length">Ningún registro coincide con los filtros.</template>
                    <template v-else-if="!materiasPrimas.length">
                      Para registrar compras primero necesitas
                      <Link :href="route('materiasPrimas.index')" class="text-indigo-600 underline">materias primas</Link>.
                    </template>
                    <template v-else>Aún no hay compras. Usa "Agregar Compra" para registrar la primera.</template>
                  </td>
                </tr>
                <tr v-for="compra in tabla.paginadas.value" :key="compra.id" class="border-b border-gray-200 hover:bg-gray-100">
                  <td class="py-3 px-6 text-left whitespace-nowrap">{{ formatoFecha(compra.fecha) }}</td>
                  <td class="py-3 px-6 text-left whitespace-nowrap">
                    <span class="px-2 py-1 rounded-full text-xs font-semibold" :class="compra.tipoTransaccion === 'compra' ? 'bg-green-100 text-green-800' : 'bg-gray-200 text-gray-700'">
                      {{ compra.tipoTransaccion === 'compra' ? 'Compra' : 'Ajuste' }}
                    </span>
                  </td>
                  <td class="py-3 px-6 text-left whitespace-nowrap">{{ compra.materia_prima?.nombre ?? '—' }}</td>
                  <td class="py-3 px-6 text-left whitespace-nowrap" :class="{ 'text-red-600': aNumero(compra.cantidad) < 0 }">
                    {{ aNumero(compra.cantidad) > 0 ? '+' : '' }}{{ formatoNumero(compra.cantidad) }} {{ compra.materia_prima?.unidadMedida }}
                  </td>
                  <td class="py-3 px-6 text-left whitespace-nowrap">{{ formatoMoneda(compra.monto) }}</td>
                  <td class="py-3 px-6 text-left whitespace-nowrap">{{ compra.categoria }}</td>
                  <td class="py-3 px-6 text-left whitespace-nowrap">{{ compra.proveedor?.nombre ?? '—' }}</td>
                  <td class="py-3 px-6 text-left whitespace-nowrap">{{ compra.usuario?.name ?? '—' }}</td>
                  <td class="py-3 px-6 text-center">
                    <div class="flex item-center justify-center">
                      <button type="button" title="Ver" @click="openModal(compra, true)" class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                      </button>
                      <button type="button" title="Editar" @click="openModal(compra)" class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                        </svg>
                      </button>
                      <button type="button" title="Eliminar" @click="deleteCompra(compra)" class="w-4 mr-2 transform hover:text-red-500 hover:scale-110">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
              <tfoot v-if="filteredCompras.length">
                <tr class="text-sm text-gray-700">
                  <td colspan="4" class="py-3 px-6 text-right font-semibold">Total en compras (sin ajustes):</td>
                  <td class="py-3 px-6 font-bold">{{ formatoMoneda(totalCompras) }}</td>
                  <td colspan="3"></td>
                </tr>
              </tfoot>
            </table>
          </div>

          <Paginacion :pagina="tabla.currentPage.value" :total="tabla.totalPages.value"
            :registros="filteredCompras.length" @cambiar="tabla.irAPagina" />

          <div class="mt-8">
            <h3 class="text-lg font-semibold mb-4">Compras por mes</h3>
            <div class="relative" style="height: 300px;">
              <Bar :data="chartData" :options="chartOptions" />
              <div v-if="!comprasPorMes.length" class="absolute inset-0 flex items-center justify-center bg-white/80 text-gray-500 text-sm">
                No hay compras para mostrar con los filtros actuales.
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <JetDialogModal :show="showModal" @close="closeModal">
      <template #title>
        {{ isViewMode ? "Ver Compra" : form.id ? "Editar Compra" : "Agregar Compra" }}
      </template>

      <template #content>
        <div v-if="!materiasPrimas.length && !isViewMode" class="text-sm text-gray-600">
          No hay materias primas registradas.
          <Link :href="route('materiasPrimas.index')" class="text-indigo-600 underline">Crea una primero</Link>.
        </div>
        <form v-else @submit.prevent="submitForm">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
            <div>
              <JetInputLabel for="tipoTransaccion" value="Tipo *" />
              <select id="tipoTransaccion" v-model="form.tipoTransaccion" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required>
                <option value="compra">Compra (suma inventario y cuenta como gasto)</option>
                <option value="ajuste">Ajuste (corrige inventario, no es gasto)</option>
              </select>
              <JetInputError :message="form.errors.tipoTransaccion" class="mt-2" />
            </div>
            <div>
              <JetInputLabel for="fecha" value="Fecha *" />
              <input id="fecha" v-model="form.fecha" type="date" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required />
              <JetInputError :message="form.errors.fecha" class="mt-2" />
            </div>
          </div>

          <div class="mb-4">
            <JetInputLabel for="materia_prima_id" value="Materia prima *" />
            <select id="materia_prima_id" v-model="form.materia_prima_id" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required>
              <option value="" disabled>Selecciona una materia prima</option>
              <option v-for="materiaPrima in materiasPrimas" :key="materiaPrima.id" :value="materiaPrima.id">
                {{ materiaPrima.nombre }} ({{ materiaPrima.unidadMedida }})
              </option>
            </select>
            <p v-if="materiaSeleccionada && !isViewMode" class="mt-1 text-xs text-gray-500">
              Inventario actual: {{ formatoNumero(materiaSeleccionada.cantidadDisponible) }} {{ materiaSeleccionada.unidadMedida }} ·
              Costo unitario: {{ formatoMoneda(materiaSeleccionada.costoUnitario) }}
            </p>
            <JetInputError :message="form.errors.materia_prima_id" class="mt-2" />
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
            <div>
              <JetInputLabel for="cantidad" :value="`Cantidad${materiaSeleccionada ? ` (${materiaSeleccionada.unidadMedida})` : ''} *`" />
              <input id="cantidad" v-model="form.cantidad" type="number" step="0.01" :min="form.tipoTransaccion === 'compra' ? 0.01 : undefined" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required />
              <p v-if="form.tipoTransaccion === 'ajuste' && !isViewMode" class="mt-1 text-xs text-gray-500">Usa un número negativo para restar (merma).</p>
              <JetInputError :message="form.errors.cantidad" class="mt-2" />
            </div>
            <div>
              <JetInputLabel for="monto" value="Monto total (Q) *" />
              <input id="monto" v-model="form.monto" type="number" step="0.01" min="0" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required />
              <button v-if="!isViewMode && montoSugerido > 0" type="button" class="mt-1 text-xs text-indigo-600 hover:text-indigo-900" @click="form.monto = montoSugerido.toFixed(2)">
                Usar {{ formatoMoneda(montoSugerido) }} (cantidad × costo unitario)
              </button>
              <JetInputError :message="form.errors.monto" class="mt-2" />
            </div>
          </div>

          <div class="mb-4">
            <JetInputLabel for="descripcion" value="Descripción *" />
            <textarea id="descripcion" v-model="form.descripcion" maxlength="255" rows="2" placeholder="Ej. Proveedor, número de factura..." class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required></textarea>
            <JetInputError :message="form.errors.descripcion" class="mt-2" />
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
            <div>
              <JetInputLabel for="categoria" value="Categoría *" />
              <input id="categoria" v-model="form.categoria" type="text" list="categorias-compras" maxlength="255" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required />
              <datalist id="categorias-compras">
                <option v-for="categoria in categorias" :key="categoria" :value="categoria" />
              </datalist>
              <JetInputError :message="form.errors.categoria" class="mt-2" />
            </div>
            <div>
              <JetInputLabel for="usuario_id" value="Registrado por *" />
              <select id="usuario_id" v-model="form.usuario_id" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required>
                <option v-for="usuario in usuarios" :key="usuario.id" :value="usuario.id">
                  {{ usuario.name }}
                </option>
              </select>
              <JetInputError :message="form.errors.usuario_id" class="mt-2" />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
            <div>
              <JetInputLabel for="proveedor_id" value="Proveedor" />
              <select id="proveedor_id" v-model="form.proveedor_id" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode">
                <option value="">Sin proveedor</option>
                <option v-for="p in proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option>
              </select>
              <JetInputError :message="form.errors.proveedor_id" class="mt-2" />
            </div>
            <div>
              <JetInputLabel for="fecha_vencimiento" value="Vence (lote comprado)" />
              <input id="fecha_vencimiento" v-model="form.fecha_vencimiento" type="date" :min="form.fecha" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" />
              <JetInputError :message="form.errors.fecha_vencimiento" class="mt-2" />
            </div>
          </div>

          <div v-if="editingCompra" class="mb-4 text-sm text-gray-600">
            <p><strong>Fecha de creación:</strong> {{ formatoFechaHora(editingCompra.created_at) }}</p>
            <p><strong>Última actualización:</strong> {{ formatoFechaHora(editingCompra.updated_at) }}</p>
          </div>
        </form>
      </template>

      <template #footer>
        <JetSecondaryButton @click="closeModal">
          {{ isViewMode ? 'Cerrar' : 'Cancelar' }}
        </JetSecondaryButton>

        <button v-if="!isViewMode && materiasPrimas.length" type="button" class="ml-3 inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition" :disabled="form.processing" @click="submitForm">
          {{ form.id ? "Actualizar" : "Guardar" }}
        </button>
      </template>
    </JetDialogModal>
  </AppLayout>
</template>
