<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, router, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import JetDialogModal from '@/Components/DialogModal.vue';
import JetSecondaryButton from '@/Components/SecondaryButton.vue';
import JetInputLabel from '@/Components/InputLabel.vue';
import JetInputError from '@/Components/InputError.vue';
import Paginacion from '@/Components/Paginacion.vue';
import { useTabla } from '@/utils/useTabla';
import { aNumero, formatoMoneda, formatoNumero, descargarLibro } from '@/utils/formato';

const props = defineProps({
    productos: { type: Array, default: () => [] },
    materiasPrimas: { type: Array, default: () => [] },
});

const showModal = ref(false);
const showRawMaterialModal = ref(false);
const isViewMode = ref(false);
const editingId = ref(null);
const search = ref('');
const selectedCategoria = ref('');
const stockFilter = ref('all');

// Se busca en props cada vez para que la receta se actualice al agregar/quitar materias primas.
const editingProducto = computed(() => props.productos.find((p) => p.id === editingId.value) ?? null);

const columnas = [
    { clave: 'nombre', etiqueta: 'Nombre' },
    { clave: 'categoria', etiqueta: 'Categoría' },
    { clave: 'precio', etiqueta: 'Precio' },
    { clave: 'costo', etiqueta: 'Costo MP' },
    { clave: 'cantidadDisponible', etiqueta: 'Disponible' },
    { clave: 'stock_minimo', etiqueta: 'Stock mínimo' },
];

const form = useForm({
    id: null,
    nombre: '',
    categoria: '',
    precio: '',
    stock_minimo: 0,
    cantidadDisponible: 0,
});

const rawMaterialForm = useForm({
    producto_id: '',
    materia_prima_id: '',
    cantidad_por_unidad: '',
});

const stockBajo = (p) => p.cantidadDisponible <= p.stock_minimo;

/** Costo de materia prima por unidad, según la receta. */
const costoReceta = (p) =>
    (p.materias_primas ?? []).reduce(
        (total, mp) => total + aNumero(mp.pivot?.cantidad_por_unidad) * aNumero(mp.costoUnitario),
        0
    );

const filteredProductos = computed(() => {
    const texto = search.value.trim().toLowerCase();
    return props.productos.filter((p) =>
        (!texto || p.nombre.toLowerCase().includes(texto) || p.categoria.toLowerCase().includes(texto)) &&
        (!selectedCategoria.value || p.categoria === selectedCategoria.value) &&
        (stockFilter.value === 'all' || stockBajo(p))
    );
});

const tabla = useTabla(filteredProductos, { columnas: { costo: costoReceta } });
watch([search, selectedCategoria, stockFilter], tabla.reiniciarPagina);

const categorias = computed(() => [...new Set(props.productos.map((p) => p.categoria))].sort());

const openModal = (producto = null, viewMode = false) => {
    isViewMode.value = viewMode;
    form.clearErrors();
    if (producto) {
        editingId.value = producto.id;
        form.id = producto.id;
        form.nombre = producto.nombre;
        form.categoria = producto.categoria;
        form.precio = producto.precio;
        form.stock_minimo = producto.stock_minimo;
        form.cantidadDisponible = producto.cantidadDisponible;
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
        form.put(route('productos.update', form.id), opciones);
    } else {
        form.post(route('productos.store'), opciones);
    }
};

const deleteProducto = (producto) => {
    if (confirm(`¿Eliminar el producto "${producto.nombre}"?`)) {
        router.delete(route('productos.destroy', producto.id), { preserveScroll: true });
    }
};

const exportProductos = () => {
    descargarLibro([{
        nombre: 'Productos',
        titulo: 'Chocolatería · Catálogo de productos',
        columnas: [
            { clave: 'nombre', titulo: 'Nombre', ancho: 34 },
            { clave: 'categoria', titulo: 'Categoría', ancho: 16 },
            { clave: 'precio', titulo: 'Precio', formato: 'moneda', ancho: 14 },
            { clave: 'costo', titulo: 'Costo materia prima', formato: 'moneda', ancho: 22 },
            { clave: 'disponible', titulo: 'Disponible', formato: 'entero', ancho: 13, total: true },
            { clave: 'minimo', titulo: 'Stock mínimo', formato: 'entero', ancho: 14 },
            { clave: 'receta', titulo: 'Receta', ancho: 60 },
        ],
        filas: tabla.ordenadas.value.map((p) => ({
            nombre: p.nombre,
            categoria: p.categoria,
            precio: aNumero(p.precio),
            costo: Number(costoReceta(p).toFixed(2)),
            disponible: aNumero(p.cantidadDisponible),
            minimo: aNumero(p.stock_minimo),
            receta: (p.materias_primas ?? [])
                .map((mp) => `${mp.nombre}: ${formatoNumero(mp.pivot.cantidad_por_unidad, 3)} ${mp.unidadMedida}`)
                .join(', '),
        })),
    }], 'productos.xlsx');
};

const openRawMaterialModal = (producto = null) => {
    rawMaterialForm.reset();
    rawMaterialForm.clearErrors();
    if (producto) rawMaterialForm.producto_id = producto.id;
    showRawMaterialModal.value = true;
};

const closeRawMaterialModal = () => {
    showRawMaterialModal.value = false;
    rawMaterialForm.reset();
    rawMaterialForm.clearErrors();
};

const materiaSeleccionada = computed(() =>
    props.materiasPrimas.find((mp) => mp.id === rawMaterialForm.materia_prima_id)
);

const submitRawMaterialForm = () => {
    rawMaterialForm.post(route('producto.materia-prima.store'), {
        preserveScroll: true,
        onSuccess: () => closeRawMaterialModal(),
    });
};

const deleteRawMaterial = (productoId, materiaPrima) => {
    if (confirm(`¿Quitar "${materiaPrima.nombre}" de la receta?`)) {
        router.delete(
            route('producto.materia-prima.destroy', { producto: productoId, materiaPrima: materiaPrima.id }),
            { preserveScroll: true, preserveState: true }
        );
    }
};
</script>

<template>
    <AppLayout title="Gestión de Productos">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Gestión de Productos
            </h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                    <div class="mb-4 flex justify-between">
                        <button type="button" @click="openModal()"
                            class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition">
                            Agregar Producto
                        </button>
                        <button type="button" @click="exportProductos" :disabled="!filteredProductos.length"
                            class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:text-gray-500 focus:outline-none focus:border-blue-300 focus:ring focus:ring-blue-200 active:text-gray-800 active:bg-gray-50 disabled:opacity-25 transition">
                            Exportar Productos
                        </button>
                    </div>

                    <div class="mb-4 grid grid-cols-1 md:grid-cols-3 gap-4">
                        <input v-model="search" type="text" placeholder="Buscar producto o categoría..."
                            class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
                        <select v-model="selectedCategoria"
                            class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm">
                            <option value="">Todas las categorías</option>
                            <option v-for="categoria in categorias" :key="categoria" :value="categoria">
                                {{ categoria }}
                            </option>
                        </select>
                        <select v-model="stockFilter"
                            class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm">
                            <option value="all">Todos los productos</option>
                            <option value="low">Stock bajo (en o por debajo del mínimo)</option>
                        </select>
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
                                        {{ productos.length ? 'Ningún producto coincide con los filtros.' : 'Aún no hay productos. Usa "Agregar Producto" para crear el primero.' }}
                                    </td>
                                </tr>
                                <tr v-for="producto in tabla.paginadas.value" :key="producto.id"
                                    class="border-b border-gray-200 hover:bg-gray-100">
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ producto.nombre }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ producto.categoria }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ formatoMoneda(producto.precio) }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">
                                        <span v-if="producto.materias_primas?.length">{{ formatoMoneda(costoReceta(producto)) }}</span>
                                        <span v-else class="text-amber-600" title="Sin receta: el dashboard no puede calcular su costo">Sin receta</span>
                                    </td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap"
                                        :class="{ 'text-red-600 font-semibold': stockBajo(producto) }">
                                        {{ producto.cantidadDisponible }}
                                    </td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ producto.stock_minimo }}</td>
                                    <td class="py-3 px-6 text-center">
                                        <div class="flex item-center justify-center">
                                            <button type="button" title="Ver" @click="openModal(producto, true)"
                                                class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                </svg>
                                            </button>
                                            <button type="button" title="Editar" @click="openModal(producto)"
                                                class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                                </svg>
                                            </button>
                                            <button type="button" title="Eliminar" @click="deleteProducto(producto)"
                                                class="w-4 mr-2 transform hover:text-red-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                            <button type="button" title="Agregar materia prima a la receta" @click="openRawMaterialModal(producto)"
                                                class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <Paginacion :pagina="tabla.currentPage.value" :total="tabla.totalPages.value"
                        :registros="filteredProductos.length" @cambiar="tabla.irAPagina" />
                </div>
            </div>
        </div>

        <!-- Product Modal -->
        <JetDialogModal :show="showModal" @close="closeModal">
            <template #title>
                {{ isViewMode ? "Ver Producto" : form.id ? "Editar Producto" : "Agregar Producto" }}
            </template>

            <template #content>
                <form @submit.prevent="submitForm">
                    <div class="mb-4">
                        <JetInputLabel for="nombre" value="Nombre *" />
                        <input id="nombre" v-model="form.nombre" type="text" maxlength="255"
                            class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                            :disabled="isViewMode" required />
                        <JetInputError :message="form.errors.nombre" class="mt-2" />
                    </div>

                    <div class="mb-4">
                        <JetInputLabel for="categoria" value="Categoría *" />
                        <input id="categoria" v-model="form.categoria" type="text" list="categorias-productos" maxlength="255"
                            class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                            :disabled="isViewMode" required />
                        <datalist id="categorias-productos">
                            <option v-for="categoria in categorias" :key="categoria" :value="categoria" />
                        </datalist>
                        <JetInputError :message="form.errors.categoria" class="mt-2" />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
                        <div>
                            <JetInputLabel for="precio" value="Precio (Q) *" />
                            <input id="precio" v-model="form.precio" type="number" step="0.01" min="0"
                                class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                                :disabled="isViewMode" required />
                            <JetInputError :message="form.errors.precio" class="mt-2" />
                        </div>
                        <div>
                            <JetInputLabel for="cantidadDisponible" value="Cantidad disponible *" />
                            <input id="cantidadDisponible" v-model="form.cantidadDisponible" type="number" step="1" min="0"
                                class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                                :disabled="isViewMode" required />
                            <JetInputError :message="form.errors.cantidadDisponible" class="mt-2" />
                        </div>
                        <div>
                            <JetInputLabel for="stock_minimo" value="Stock mínimo *" />
                            <input id="stock_minimo" v-model="form.stock_minimo" type="number" step="1" min="0"
                                class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                                :disabled="isViewMode" required />
                            <JetInputError :message="form.errors.stock_minimo" class="mt-2" />
                        </div>
                    </div>

                    <div v-if="editingProducto" class="mb-4">
                        <div class="flex justify-between items-center mb-2">
                            <h3 class="font-bold">Receta (materia prima por unidad)</h3>
                            <button v-if="!isViewMode" type="button" class="text-sm text-indigo-600 hover:text-indigo-900"
                                @click="openRawMaterialModal(editingProducto)">+ Agregar</button>
                        </div>
                        <p v-if="!editingProducto.materias_primas?.length" class="text-sm text-gray-500">
                            Sin materias primas. Agrégalas para que el dashboard calcule el costo y el margen de este producto.
                        </p>
                        <ul v-else class="text-sm">
                            <li v-for="mp in editingProducto.materias_primas" :key="mp.id"
                                class="flex justify-between items-center py-1 border-b border-gray-100">
                                <span>
                                    {{ mp.nombre }} — {{ formatoNumero(mp.pivot.cantidad_por_unidad, 3) }} {{ mp.unidadMedida }}
                                    <span class="text-gray-500">({{ formatoMoneda(aNumero(mp.pivot.cantidad_por_unidad) * aNumero(mp.costoUnitario)) }})</span>
                                </span>
                                <button v-if="!isViewMode" type="button" class="text-red-600 hover:text-red-800"
                                    @click="deleteRawMaterial(editingProducto.id, mp)">
                                    Quitar
                                </button>
                            </li>
                            <li class="flex justify-between pt-2 font-semibold">
                                <span>Costo por unidad</span>
                                <span>{{ formatoMoneda(costoReceta(editingProducto)) }}</span>
                            </li>
                        </ul>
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

        <!-- Raw Material Modal -->
        <JetDialogModal :show="showRawMaterialModal" @close="closeRawMaterialModal">
            <template #title>
                Agregar Materia Prima a la Receta
            </template>

            <template #content>
                <div v-if="!materiasPrimas.length" class="text-sm text-gray-600">
                    No hay materias primas registradas.
                    <Link :href="route('materiasPrimas.index')" class="text-indigo-600 underline">Crea una primero</Link>.
                </div>
                <form v-else @submit.prevent="submitRawMaterialForm">
                    <div class="mb-4">
                        <JetInputLabel for="raw_material_producto" value="Producto" />
                        <select id="raw_material_producto" v-model="rawMaterialForm.producto_id"
                            class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                            required>
                            <option value="" disabled>Selecciona un producto</option>
                            <option v-for="producto in productos" :key="producto.id" :value="producto.id">
                                {{ producto.nombre }}
                            </option>
                        </select>
                        <JetInputError :message="rawMaterialForm.errors.producto_id" class="mt-2" />
                    </div>

                    <div class="mb-4">
                        <JetInputLabel for="raw_material" value="Materia prima" />
                        <select id="raw_material" v-model="rawMaterialForm.materia_prima_id"
                            class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                            required>
                            <option value="" disabled>Selecciona una materia prima</option>
                            <option v-for="mp in materiasPrimas" :key="mp.id" :value="mp.id">
                                {{ mp.nombre }} ({{ mp.unidadMedida }})
                            </option>
                        </select>
                        <JetInputError :message="rawMaterialForm.errors.materia_prima_id" class="mt-2" />
                    </div>

                    <div class="mb-4">
                        <JetInputLabel for="cantidad_por_unidad"
                            :value="`Cantidad por unidad de producto${materiaSeleccionada ? ` (${materiaSeleccionada.unidadMedida})` : ''}`" />
                        <input id="cantidad_por_unidad" v-model="rawMaterialForm.cantidad_por_unidad" type="number"
                            step="0.001" min="0.001"
                            class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                            required />
                        <p class="mt-1 text-xs text-gray-500">Si la materia prima ya está en la receta, se actualiza la cantidad.</p>
                        <JetInputError :message="rawMaterialForm.errors.cantidad_por_unidad" class="mt-2" />
                    </div>
                </form>
            </template>

            <template #footer>
                <JetSecondaryButton @click="closeRawMaterialModal">
                    Cancelar
                </JetSecondaryButton>

                <button v-if="materiasPrimas.length" type="button"
                    class="ml-3 inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition"
                    :disabled="rawMaterialForm.processing" @click="submitRawMaterialForm">
                    Agregar a la receta
                </button>
            </template>
        </JetDialogModal>
    </AppLayout>
</template>
