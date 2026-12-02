<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import JetDialogModal from '@/Components/DialogModal.vue';
import JetSecondaryButton from '@/Components/SecondaryButton.vue';
import JetInputLabel from '@/Components/InputLabel.vue';
import JetInputError from '@/Components/InputError.vue';
import Paginacion from '@/Components/Paginacion.vue';
import { useTabla } from '@/utils/useTabla';
import { formatoFechaHora, fechaEnRango, descargarLibro } from '@/utils/formato';

const props = defineProps({
    clientes: { type: Array, default: () => [] },
});

const showModal = ref(false);
const isViewMode = ref(false);
const editingCliente = ref(null);
const search = ref('');
const fechaInicio = ref('');
const fechaFin = ref('');

const columnas = [
    { clave: 'nombre', etiqueta: 'Nombre' },
    { clave: 'email', etiqueta: 'Email' },
    { clave: 'telefono', etiqueta: 'Teléfono' },
    { clave: 'ventas_count', etiqueta: 'Ventas' },
    { clave: 'created_at', etiqueta: 'Fecha de creación' },
    { clave: 'updated_at', etiqueta: 'Última actualización' },
];

const form = useForm({
    id: null,
    nombre: '',
    email: '',
    telefono: '',
});

const filteredClientes = computed(() => {
    const texto = search.value.trim().toLowerCase();
    return props.clientes.filter((c) =>
        (!texto ||
            c.nombre?.toLowerCase().includes(texto) ||
            c.email?.toLowerCase().includes(texto) ||
            c.telefono?.toLowerCase().includes(texto)) &&
        fechaEnRango(c.created_at, fechaInicio.value, fechaFin.value)
    );
});

const tabla = useTabla(filteredClientes, { orden: 'nombre' });
watch([search, fechaInicio, fechaFin], tabla.reiniciarPagina);

const openModal = (cliente = null, viewMode = false) => {
    isViewMode.value = viewMode;
    form.clearErrors();
    if (cliente) {
        editingCliente.value = cliente;
        form.id = cliente.id;
        form.nombre = cliente.nombre;
        form.email = cliente.email ?? '';
        form.telefono = cliente.telefono ?? '';
    } else {
        editingCliente.value = null;
        form.reset();
    }
    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
    form.reset();
    form.clearErrors();
    editingCliente.value = null;
};

const submitForm = () => {
    const opciones = { preserveScroll: true, onSuccess: () => closeModal() };
    if (form.id) {
        form.put(route('clientes.update', form.id), opciones);
    } else {
        form.post(route('clientes.store'), opciones);
    }
};

const deleteCliente = (cliente) => {
    if (confirm(`¿Eliminar al cliente "${cliente.nombre}"?`)) {
        router.delete(route('clientes.destroy', cliente.id), { preserveScroll: true });
    }
};

const exportClientes = () => {
    descargarLibro([{
        nombre: 'Clientes',
        titulo: 'Chocolatería · Listado de clientes',
        columnas: [
            { clave: 'nombre', titulo: 'Nombre', ancho: 30 },
            { clave: 'email', titulo: 'Correo electrónico', ancho: 34 },
            { clave: 'telefono', titulo: 'Teléfono', ancho: 16, alinear: 'center' },
            { clave: 'ventas', titulo: 'Ventas', formato: 'entero', ancho: 12, total: true },
            { clave: 'creado', titulo: 'Fecha de creación', ancho: 24, alinear: 'center' },
        ],
        filas: tabla.ordenadas.value.map((c) => ({
            nombre: c.nombre,
            email: c.email ?? '',
            telefono: c.telefono,
            ventas: c.ventas_count ?? 0,
            creado: formatoFechaHora(c.created_at),
        })),
    }], 'clientes.xlsx');
};
</script>

<template>
    <AppLayout title="Gestión de Clientes">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Gestión de Clientes
            </h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                    <div class="mb-4 flex justify-between">
                        <button type="button" @click="openModal()"
                            class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition">
                            Agregar Cliente
                        </button>
                        <button type="button" @click="exportClientes" :disabled="!filteredClientes.length"
                            class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:text-gray-500 focus:outline-none focus:border-blue-300 focus:ring focus:ring-blue-200 active:text-gray-800 active:bg-gray-50 disabled:opacity-25 transition">
                            Exportar Clientes
                        </button>
                    </div>

                    <div class="mb-4 grid grid-cols-1 md:grid-cols-3 gap-4">
                        <input v-model="search" type="text" placeholder="Buscar por nombre, email o teléfono..."
                            class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
                        <label class="text-sm text-gray-600">Creado desde
                            <input v-model="fechaInicio" type="date"
                                class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
                        </label>
                        <label class="text-sm text-gray-600">Creado hasta
                            <input v-model="fechaFin" type="date" :min="fechaInicio || undefined"
                                class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm" />
                        </label>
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
                                        {{ clientes.length ? 'Ningún cliente coincide con los filtros.' : 'Aún no hay clientes registrados. Usa "Agregar Cliente" para crear el primero.' }}
                                    </td>
                                </tr>
                                <tr v-for="cliente in tabla.paginadas.value" :key="cliente.id"
                                    class="border-b border-gray-200 hover:bg-gray-100">
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ cliente.nombre }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ cliente.email || '—' }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ cliente.telefono }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ cliente.ventas_count ?? 0 }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ formatoFechaHora(cliente.created_at) }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ formatoFechaHora(cliente.updated_at) }}</td>
                                    <td class="py-3 px-6 text-center">
                                        <div class="flex item-center justify-center">
                                            <button type="button" title="Ver" @click="openModal(cliente, true)"
                                                class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                </svg>
                                            </button>
                                            <button type="button" title="Editar" @click="openModal(cliente)"
                                                class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                                </svg>
                                            </button>
                                            <button type="button" title="Eliminar" @click="deleteCliente(cliente)"
                                                class="w-4 mr-2 transform hover:text-red-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <Paginacion :pagina="tabla.currentPage.value" :total="tabla.totalPages.value"
                        :registros="filteredClientes.length" @cambiar="tabla.irAPagina" />
                </div>
            </div>
        </div>

        <JetDialogModal :show="showModal" @close="closeModal">
            <template #title>
                {{ isViewMode ? "Ver Cliente" : form.id ? "Editar Cliente" : "Agregar Cliente" }}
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
                        <JetInputLabel for="email" value="Email (opcional)" />
                        <input id="email" v-model="form.email" type="email" maxlength="255"
                            class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                            :disabled="isViewMode" />
                        <JetInputError :message="form.errors.email" class="mt-2" />
                    </div>

                    <div class="mb-4">
                        <JetInputLabel for="telefono" value="Teléfono *" />
                        <input id="telefono" v-model="form.telefono" type="tel" maxlength="20"
                            class="mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm"
                            :disabled="isViewMode" required />
                        <JetInputError :message="form.errors.telefono" class="mt-2" />
                    </div>

                    <div v-if="editingCliente" class="mb-4 text-sm text-gray-600">
                        <p><strong>Ventas registradas:</strong> {{ editingCliente.ventas_count ?? 0 }}</p>
                        <p><strong>Fecha de creación:</strong> {{ formatoFechaHora(editingCliente.created_at) }}</p>
                        <p><strong>Última actualización:</strong> {{ formatoFechaHora(editingCliente.updated_at) }}</p>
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
