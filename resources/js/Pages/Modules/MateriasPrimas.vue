<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, router, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import JetDialogModal from '@/Components/DialogModal.vue';
import JetSecondaryButton from '@/Components/SecondaryButton.vue';
import JetInputLabel from '@/Components/InputLabel.vue';
import JetInputError from '@/Components/InputError.vue';
import Paginacion from '@/Components/Paginacion.vue';
import ExportarMenu from '@/Components/ExportarMenu.vue';
import { useTabla } from '@/utils/useTabla';
import axios from 'axios';
import { Line } from 'vue-chartjs';
import { Chart as ChartJS, Tooltip, Legend, LineElement, LinearScale, PointElement, CategoryScale } from 'chart.js';
import { aNumero, formatoMoneda, formatoNumero, formatoFecha } from '@/utils/formato';

ChartJS.register(Tooltip, Legend, LineElement, LinearScale, PointElement, CategoryScale);

const props = defineProps({
  materiasPrimas: { type: Array, default: () => [] },
  productos: { type: Array, default: () => [] },
});

const showModal = ref(false);
const showInventoryModal = ref(false);
const showProductRelationModal = ref(false);
const isViewMode = ref(false);
const editingId = ref(null);
const search = ref('');
const stockFilter = ref('all');

const editingMateriaPrima = computed(() => props.materiasPrimas.find((mp) => mp.id === editingId.value) ?? null);

// ---- Historial de precios por proveedor ----
const precios = ref(null);
const cargandoPrecios = ref(false);
const verPrecios = async (mp) => {
    precios.value = { materia: mp, historial: [], proveedores: [] };
    cargandoPrecios.value = true;
    try {
        precios.value = (await axios.get(route('materiasPrimas.precios', mp.id))).data;
    } catch (e) {
        alert('No se pudo cargar el historial de precios.');
        precios.value = null;
    } finally {
        cargandoPrecios.value = false;
    }
};
const variacion = computed(() => {
    const h = precios.value?.historial ?? [];
    if (h.length < 2 || !h[0].precio) return null;
    return ((h[h.length - 1].precio - h[0].precio) / h[0].precio) * 100;
});
const COLORES = ['#257de0', '#c8923a', '#2f9e6b', '#8e5bd4', '#d9534f'];
const graficoPrecios = computed(() => {
    const h = precios.value?.historial ?? [];
    const nombres = [...new Set(h.map((x) => x.proveedor))];
    const fechas = [...new Set(h.map((x) => x.fecha))];
    return {
        labels: fechas.map(formatoFecha),
        datasets: nombres.map((n, i) => ({
            label: n, borderColor: COLORES[i % COLORES.length], backgroundColor: COLORES[i % COLORES.length], tension: 0.2, spanGaps: true, pointRadius: 3,
            data: fechas.map((f) => h.find((x) => x.fecha === f && x.proveedor === n)?.precio ?? null),
        })),
    };
});
const opcionesPrecios = { responsive: true, maintainAspectRatio: false,
    plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: (c) => `${c.dataset.label}: ${formatoMoneda(c.parsed.y)}` } } },
    scales: { y: { ticks: { callback: (v) => formatoMoneda(v) } } } };

const columnas = [
  { clave: 'nombre', etiqueta: 'Nombre' },
  { clave: 'cantidadDisponible', etiqueta: 'Disponible' },
  { clave: 'stock_minimo', etiqueta: 'Stock mínimo' },
  { clave: 'unidadMedida', etiqueta: 'Unidad' },
  { clave: 'costoUnitario', etiqueta: 'Costo unitario' },
  { clave: 'valor', etiqueta: 'Valor en inventario' },
];

const form = useForm({
  id: null,
  nombre: '',
  cantidadDisponible: 0,
  stock_minimo: 0,
  unidadMedida: '',
  costoUnitario: '',
});

const inventoryForm = useForm({
  materia_prima_id: '',
  cantidad: '',
  tipo: 'incremento',
});

const productRelationForm = useForm({
  materia_prima_id: '',
  producto_id: '',
  cantidad_por_unidad: '',
});

// Sin stock mínimo configurado (0) solo se alerta cuando se agotó.
const stockBajo = (mp) => aNumero(mp.cantidadDisponible) <= aNumero(mp.stock_minimo);
const valorInventario = (mp) => aNumero(mp.cantidadDisponible) * aNumero(mp.costoUnitario);

const unidades = computed(() => [...new Set(props.materiasPrimas.map((mp) => mp.unidadMedida))].sort());

const filteredMateriasPrimas = computed(() => {
  const texto = search.value.trim().toLowerCase();
  return props.materiasPrimas.filter((mp) =>
    (!texto || mp.nombre.toLowerCase().includes(texto)) &&
    (stockFilter.value === 'all' || stockBajo(mp))
  );
});

const tabla = useTabla(filteredMateriasPrimas, { columnas: { valor: valorInventario } });
watch([search, stockFilter], tabla.reiniciarPagina);

const openModal = (materiaPrima = null, viewMode = false) => {
  isViewMode.value = viewMode;
  form.clearErrors();
  if (materiaPrima) {
    editingId.value = materiaPrima.id;
    form.id = materiaPrima.id;
    form.nombre = materiaPrima.nombre;
    form.cantidadDisponible = materiaPrima.cantidadDisponible;
    form.stock_minimo = materiaPrima.stock_minimo ?? 0;
    form.unidadMedida = materiaPrima.unidadMedida;
    form.costoUnitario = materiaPrima.costoUnitario;
  } else {
    editingId.value = null;
    form.reset();
  }
  showModal.value = true;
};

const closeModal = () => {
  showModal.value = false;
  form.reset();
  form.clearErrors();
  editingId.value = null;
};

const submitForm = () => {
  const opciones = { preserveScroll: true, onSuccess: () => closeModal() };
  if (form.id) {
    form.put(route('materiasPrimas.update', form.id), opciones);
  } else {
    form.post(route('materiasPrimas.store'), opciones);
  }
};

const deleteMateriaPrima = (materiaPrima) => {
  if (confirm(`¿Eliminar la materia prima "${materiaPrima.nombre}"? También se quitará de las recetas.`)) {
    router.delete(route('materiasPrimas.destroy', materiaPrima.id), { preserveScroll: true });
  }
};

const hojasMateriasPrimas = () => ([{
    nombre: 'Materias Primas',
    titulo: 'Chocolatería · Inventario de materias primas',
    columnas: [
      { clave: 'nombre', titulo: 'Nombre', ancho: 30 },
      { clave: 'disponible', titulo: 'Disponible', formato: 'numero', ancho: 14 },
      { clave: 'minimo', titulo: 'Stock mínimo', formato: 'numero', ancho: 14 },
      { clave: 'unidad', titulo: 'Unidad', ancho: 10, alinear: 'center' },
      { clave: 'costo', titulo: 'Costo unitario', formato: 'moneda', ancho: 16 },
      { clave: 'valor', titulo: 'Valor en inventario', formato: 'moneda', ancho: 20, total: true },
      { clave: 'usada', titulo: 'Usada en', ancho: 50 },
    ],
    filas: tabla.ordenadas.value.map((mp) => ({
      nombre: mp.nombre,
      disponible: aNumero(mp.cantidadDisponible),
      minimo: aNumero(mp.stock_minimo),
      unidad: mp.unidadMedida,
      costo: aNumero(mp.costoUnitario),
      valor: Number(valorInventario(mp).toFixed(2)),
      usada: (mp.productos ?? []).map((p) => p.nombre).join(', '),
    })),
  }]);

const inventarioSeleccionado = computed(() =>
  props.materiasPrimas.find((mp) => mp.id === inventoryForm.materia_prima_id)
);

const openInventoryModal = (materiaPrima = null) => {
  inventoryForm.reset();
  inventoryForm.clearErrors();
  if (materiaPrima) inventoryForm.materia_prima_id = materiaPrima.id;
  showInventoryModal.value = true;
};

const closeInventoryModal = () => {
  showInventoryModal.value = false;
  inventoryForm.reset();
  inventoryForm.clearErrors();
};

const submitInventoryForm = () => {
  inventoryForm.post(route('materiasPrimas.update-inventory'), {
    preserveScroll: true,
    onSuccess: () => closeInventoryModal(),
  });
};

const openProductRelationModal = (materiaPrima = null) => {
  productRelationForm.reset();
  productRelationForm.clearErrors();
  if (materiaPrima) productRelationForm.materia_prima_id = materiaPrima.id;
  showProductRelationModal.value = true;
};

const closeProductRelationModal = () => {
  showProductRelationModal.value = false;
  productRelationForm.reset();
  productRelationForm.clearErrors();
};

const submitProductRelationForm = () => {
  productRelationForm.post(route('materiasPrimas.add-product-relation'), {
    preserveScroll: true,
    onSuccess: () => closeProductRelationModal(),
  });
};

const deleteProductRelation = (materiaPrimaId, producto) => {
  if (confirm(`¿Quitar esta materia prima de la receta de "${producto.nombre}"?`)) {
    router.delete(
      route('materiasPrimas.remove-product-relation', { materiaPrima: materiaPrimaId, producto: producto.id }),
      { preserveScroll: true, preserveState: true }
    );
  }
};
</script>

<template>
  <AppLayout title="Gestión de Materias Primas">
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        Gestión de Materias Primas
      </h2>
    </template>

    <div class="py-12">
      <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
          <div class="mb-4 flex justify-between">
            <button type="button" @click="openModal()" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition">
              Agregar Materia Prima
            </button>
            <ExportarMenu :hojas="hojasMateriasPrimas" archivo="materias_primas" :disabled="!filteredMateriasPrimas.length" />
          </div>

          <div class="mb-4 grid grid-cols-1 md:grid-cols-2 gap-4">
            <input v-model="search" type="text" placeholder="Buscar materia prima..." class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
            <select v-model="stockFilter" class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm">
              <option value="all">Todas las materias primas</option>
              <option value="low">Stock bajo (en o por debajo del mínimo)</option>
            </select>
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
                    {{ materiasPrimas.length ? 'Ninguna materia prima coincide con los filtros.' : 'Aún no hay materias primas. Usa "Agregar Materia Prima" para crear la primera.' }}
                  </td>
                </tr>
                <tr v-for="materiaPrima in tabla.paginadas.value" :key="materiaPrima.id" class="border-b border-gray-200 hover:bg-gray-100">
                  <td class="py-3 px-6 text-left whitespace-nowrap">{{ materiaPrima.nombre }}</td>
                  <td class="py-3 px-6 text-left whitespace-nowrap" :class="{ 'text-red-600 font-semibold': stockBajo(materiaPrima) }">
                    {{ formatoNumero(materiaPrima.cantidadDisponible) }}
                  </td>
                  <td class="py-3 px-6 text-left whitespace-nowrap">{{ formatoNumero(materiaPrima.stock_minimo) }}</td>
                  <td class="py-3 px-6 text-left whitespace-nowrap">{{ materiaPrima.unidadMedida }}</td>
                  <td class="py-3 px-6 text-left whitespace-nowrap">{{ formatoMoneda(materiaPrima.costoUnitario) }}</td>
                  <td class="py-3 px-6 text-left whitespace-nowrap">{{ formatoMoneda(valorInventario(materiaPrima)) }}</td>
                  <td class="py-3 px-6 text-center">
                    <div class="flex item-center justify-center">
                      <button type="button" title="Ver" @click="openModal(materiaPrima, true)" class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                      </button>
                      <button type="button" title="Historial de precios y proveedores" @click="verPrecios(materiaPrima)" class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z" />
                        </svg>
                      </button>
                      <button type="button" title="Editar" @click="openModal(materiaPrima)" class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                        </svg>
                      </button>
                      <button type="button" title="Eliminar" @click="deleteMateriaPrima(materiaPrima)" class="w-4 mr-2 transform hover:text-red-500 hover:scale-110">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                      </button>
                      <button type="button" title="Ajustar inventario" @click="openInventoryModal(materiaPrima)" class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                        </svg>
                      </button>
                      <button type="button" title="Usar en un producto" @click="openProductRelationModal(materiaPrima)" class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                        </svg>
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <Paginacion :pagina="tabla.currentPage.value" :total="tabla.totalPages.value"
            :registros="filteredMateriasPrimas.length" @cambiar="tabla.irAPagina" />
        </div>
      </div>
    </div>

    <!-- Materia Prima Modal -->
    <JetDialogModal :show="showModal" @close="closeModal">
      <template #title>
        {{ isViewMode ? "Ver Materia Prima" : form.id ? "Editar Materia Prima" : "Agregar Materia Prima" }}
      </template>

      <template #content>
        <form @submit.prevent="submitForm">
          <div class="mb-4">
            <JetInputLabel for="nombre" value="Nombre *" />
            <input id="nombre" v-model="form.nombre" type="text" maxlength="255" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required />
            <JetInputError :message="form.errors.nombre" class="mt-2" />
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
            <div>
              <JetInputLabel for="unidadMedida" value="Unidad de medida *" />
              <input id="unidadMedida" v-model="form.unidadMedida" type="text" list="unidades-medida" maxlength="50" placeholder="kg, g, L, unidad..." class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required />
              <datalist id="unidades-medida">
                <option v-for="u in unidades" :key="u" :value="u" />
              </datalist>
              <JetInputError :message="form.errors.unidadMedida" class="mt-2" />
            </div>
            <div>
              <JetInputLabel for="costoUnitario" value="Costo unitario (Q) *" />
              <input id="costoUnitario" v-model="form.costoUnitario" type="number" step="0.01" min="0" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required />
              <JetInputError :message="form.errors.costoUnitario" class="mt-2" />
            </div>
            <div>
              <JetInputLabel for="cantidadDisponible" value="Cantidad disponible *" />
              <input id="cantidadDisponible" v-model="form.cantidadDisponible" type="number" step="0.01" min="0" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode || !!form.id" required />
              <p v-if="form.id" class="mt-1 text-xs text-gray-500">Para corregirla usa «Ajustar inventario» o un Conteo físico (queda registrado).</p>
              <JetInputError :message="form.errors.cantidadDisponible" class="mt-2" />
            </div>
            <div>
              <JetInputLabel for="stock_minimo" value="Stock mínimo *" />
              <input id="stock_minimo" v-model="form.stock_minimo" type="number" step="0.01" min="0" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" :disabled="isViewMode" required />
              <JetInputError :message="form.errors.stock_minimo" class="mt-2" />
            </div>
          </div>

          <div v-if="editingMateriaPrima" class="mb-4">
            <h3 class="font-bold mb-2">Productos que la usan</h3>
            <p v-if="!editingMateriaPrima.productos?.length" class="text-sm text-gray-500">Ningún producto la usa todavía.</p>
            <ul v-else class="text-sm">
              <li v-for="producto in editingMateriaPrima.productos" :key="producto.id" class="flex justify-between items-center py-1 border-b border-gray-100">
                <span>{{ producto.nombre }} — {{ formatoNumero(producto.pivot.cantidad_por_unidad, 3) }} {{ editingMateriaPrima.unidadMedida }} por unidad</span>
                <button v-if="!isViewMode" type="button" class="text-red-600 hover:text-red-800" @click="deleteProductRelation(editingMateriaPrima.id, producto)">
                  Quitar
                </button>
              </li>
            </ul>
          </div>
        </form>
      </template>

      <template #footer>
        <JetSecondaryButton @click="closeModal">
          {{ isViewMode ? 'Cerrar' : 'Cancelar' }}
        </JetSecondaryButton>

        <button v-if="!isViewMode" type="button" class="ml-3 inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition" :disabled="form.processing" @click="submitForm">
          {{ form.id ? "Actualizar" : "Guardar" }}
        </button>
      </template>
    </JetDialogModal>

    <!-- Inventory Modal -->
    <JetDialogModal :show="showInventoryModal" @close="closeInventoryModal">
      <template #title>
        Ajustar Inventario
      </template>

      <template #content>
        <form @submit.prevent="submitInventoryForm">
          <div class="mb-4">
            <JetInputLabel for="inventario_materia_prima" value="Materia prima" />
            <select id="inventario_materia_prima" v-model="inventoryForm.materia_prima_id" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" required>
              <option value="" disabled>Selecciona una materia prima</option>
              <option v-for="mp in materiasPrimas" :key="mp.id" :value="mp.id">
                {{ mp.nombre }}
              </option>
            </select>
            <p v-if="inventarioSeleccionado" class="mt-1 text-xs text-gray-500">
              Disponible ahora: {{ formatoNumero(inventarioSeleccionado.cantidadDisponible) }} {{ inventarioSeleccionado.unidadMedida }}
            </p>
            <JetInputError :message="inventoryForm.errors.materia_prima_id" class="mt-2" />
          </div>

          <div class="mb-4">
            <JetInputLabel for="inventario_tipo" value="Tipo de ajuste" />
            <select id="inventario_tipo" v-model="inventoryForm.tipo" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" required>
              <option value="incremento">Incremento (entrada)</option>
              <option value="decremento">Decremento (merma / salida)</option>
            </select>
            <JetInputError :message="inventoryForm.errors.tipo" class="mt-2" />
          </div>

          <div class="mb-4">
            <JetInputLabel for="inventario_cantidad" value="Cantidad" />
            <input id="inventario_cantidad" v-model="inventoryForm.cantidad" type="number" step="0.01" min="0.01" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" required />
            <JetInputError :message="inventoryForm.errors.cantidad" class="mt-2" />
          </div>
          <p class="text-xs text-gray-500">El ajuste queda registrado en Compras como tipo "ajuste" (no cuenta como gasto en el dashboard).</p>
        </form>
      </template>

      <template #footer>
        <JetSecondaryButton @click="closeInventoryModal">
          Cancelar
        </JetSecondaryButton>

        <button type="button" class="ml-3 inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition" :disabled="inventoryForm.processing" @click="submitInventoryForm">
          Guardar ajuste
        </button>
      </template>
    </JetDialogModal>

    <!-- Product Relation Modal -->
    <JetDialogModal :show="showProductRelationModal" @close="closeProductRelationModal">
      <template #title>
        Usar en un Producto
      </template>

      <template #content>
        <div v-if="!productos.length" class="text-sm text-gray-600">
          No hay productos registrados.
          <Link :href="route('productos')" class="text-indigo-600 underline">Crea uno primero</Link>.
        </div>
        <form v-else @submit.prevent="submitProductRelationForm">
          <div class="mb-4">
            <JetInputLabel for="product_relation_materia_prima" value="Materia prima" />
            <select id="product_relation_materia_prima" v-model="productRelationForm.materia_prima_id" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" required>
              <option value="" disabled>Selecciona una materia prima</option>
              <option v-for="mp in materiasPrimas" :key="mp.id" :value="mp.id">
                {{ mp.nombre }} ({{ mp.unidadMedida }})
              </option>
            </select>
            <JetInputError :message="productRelationForm.errors.materia_prima_id" class="mt-2" />
          </div>

          <div class="mb-4">
            <JetInputLabel for="product_relation_producto" value="Producto" />
            <select id="product_relation_producto" v-model="productRelationForm.producto_id" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" required>
              <option value="" disabled>Selecciona un producto</option>
              <option v-for="producto in productos" :key="producto.id" :value="producto.id">
                {{ producto.nombre }}
              </option>
            </select>
            <JetInputError :message="productRelationForm.errors.producto_id" class="mt-2" />
          </div>

          <div class="mb-4">
            <JetInputLabel for="cantidad_por_unidad" value="Cantidad por unidad de producto" />
            <input id="cantidad_por_unidad" v-model="productRelationForm.cantidad_por_unidad" type="number" step="0.001" min="0.001" class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" required />
            <p class="mt-1 text-xs text-gray-500">Si ya estaba en la receta, se actualiza la cantidad.</p>
            <JetInputError :message="productRelationForm.errors.cantidad_por_unidad" class="mt-2" />
          </div>
        </form>
      </template>

      <template #footer>
        <JetSecondaryButton @click="closeProductRelationModal">
          Cancelar
        </JetSecondaryButton>

        <button v-if="productos.length" type="button" class="ml-3 inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition" :disabled="productRelationForm.processing" @click="submitProductRelationForm">
          Guardar
        </button>
      </template>
    </JetDialogModal>
    <!-- Historial de precios -->
    <JetDialogModal :show="!!precios" @close="precios = null" max-width="3xl">
      <template #title>Historial de precios · {{ precios?.materia?.nombre }}</template>
      <template #content>
        <p v-if="cargandoPrecios" class="text-sm text-gray-500">Cargando...</p>
        <div v-else-if="precios" class="space-y-4 text-sm">
          <p v-if="!precios.historial.length" class="text-gray-500">Aún no hay compras de esta materia prima.</p>
          <template v-else>
            <div class="flex flex-wrap gap-4 text-gray-700">
              <span>Precio actual: <strong>{{ formatoMoneda(precios.materia.costoUnitario) }}</strong> / {{ precios.materia.unidadMedida }}</span>
              <span v-if="variacion !== null" :class="variacion > 0 ? 'text-red-700' : 'text-green-700'">
                Variación desde la primera compra: <strong>{{ variacion > 0 ? '+' : '' }}{{ variacion.toFixed(1) }}%</strong>
              </span>
            </div>
            <div style="height: 220px;"><Line :data="graficoPrecios" :options="opcionesPrecios" /></div>
            <table class="w-full">
              <thead><tr class="text-xs uppercase text-gray-500 border-b">
                <th class="text-left py-1">Proveedor</th><th class="text-right">Compras</th><th class="text-right">Último</th><th class="text-right">Promedio</th><th class="text-right">Mínimo</th><th class="text-right">Máximo</th></tr></thead>
              <tbody>
                <tr v-for="(p, i) in precios.proveedores" :key="p.proveedor" class="border-b border-gray-100">
                  <td class="py-1">{{ p.proveedor }} <span v-if="i === 0 && precios.proveedores.length > 1" class="ml-1 text-xs px-1.5 py-0.5 rounded bg-green-100 text-green-800">más barato</span></td>
                  <td class="text-right">{{ p.compras }}</td>
                  <td class="text-right tabular-nums">{{ formatoMoneda(p.ultimo) }}</td>
                  <td class="text-right tabular-nums">{{ formatoMoneda(p.promedio) }}</td>
                  <td class="text-right tabular-nums">{{ formatoMoneda(p.minimo) }}</td>
                  <td class="text-right tabular-nums">{{ formatoMoneda(p.maximo) }}</td>
                </tr>
              </tbody>
            </table>
            <details>
              <summary class="cursor-pointer text-gray-600">Ver las {{ precios.historial.length }} compras</summary>
              <div class="max-h-48 overflow-y-auto mt-2">
                <table class="w-full text-xs">
                  <tbody>
                    <tr v-for="(h, i) in [...precios.historial].reverse()" :key="i" class="border-b border-gray-100">
                      <td class="py-1">{{ formatoFecha(h.fecha) }}</td><td>{{ h.proveedor }}</td>
                      <td class="text-right">{{ formatoNumero(h.cantidad) }}</td><td class="text-right tabular-nums">{{ formatoMoneda(h.precio) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </details>
          </template>
        </div>
      </template>
      <template #footer>
        <JetSecondaryButton @click="precios = null">Cerrar</JetSecondaryButton>
      </template>
    </JetDialogModal>
  </AppLayout>
</template>
