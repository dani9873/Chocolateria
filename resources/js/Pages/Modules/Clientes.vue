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
import {
    aNumero, formatoMoneda, formatoFechaHora, fechaEnRango, descargarLibro,
    TIPOS_CLIENTE, diasParaCumple, formatoCumple,
} from '@/utils/formato';

const props = defineProps({
    clientes: { type: Array, default: () => [] },
});

const input = 'mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm';

const showModal = ref(false);
const isViewMode = ref(false);
const editingCliente = ref(null);
const search = ref('');
const filtroTipo = ref('');
const soloConSaldo = ref(false);
const fechaInicio = ref('');
const fechaFin = ref('');

const columnas = [
    { clave: 'nombre', etiqueta: 'Nombre' },
    { clave: 'tipo_cliente', etiqueta: 'Tipo' },
    { clave: 'telefono', etiqueta: 'Teléfono' },
    { clave: 'cumple', etiqueta: 'Cumpleaños' },
    { clave: 'ventas_count', etiqueta: 'Ventas' },
    { clave: 'total_comprado', etiqueta: 'Total comprado' },
    { clave: 'saldo_pendiente', etiqueta: 'Saldo pendiente' },
];

const colorTipo = (tipo) => ({
    consumidor_final: 'bg-gray-100 text-gray-700',
    empresa: 'bg-blue-100 text-blue-800',
    restaurante_hotel: 'bg-amber-100 text-amber-800',
    revendedor: 'bg-purple-100 text-purple-800',
}[tipo] ?? 'bg-gray-100 text-gray-700');

const form = useForm({
    id: null,
    nombre: '',
    email: '',
    telefono: '',
    tipo_cliente: 'consumidor_final',
    fecha_nacimiento: '',
    preferencias: '',
    notas: '',
    descuento_habitual: 0,
    dias_credito: 0,
});

const filteredClientes = computed(() => {
    const texto = search.value.trim().toLowerCase();
    return props.clientes.filter((c) =>
        (!texto ||
            c.nombre?.toLowerCase().includes(texto) ||
            c.email?.toLowerCase().includes(texto) ||
            c.telefono?.toLowerCase().includes(texto) ||
            c.preferencias?.toLowerCase().includes(texto)) &&
        (!filtroTipo.value || c.tipo_cliente === filtroTipo.value) &&
        (!soloConSaldo.value || aNumero(c.saldo_pendiente) > 0) &&
        fechaEnRango(c.created_at, fechaInicio.value, fechaFin.value)
    );
});

const tabla = useTabla(filteredClientes, {
    orden: 'nombre',
    columnas: { cumple: (c) => diasParaCumple(c.fecha_nacimiento) ?? 9999 },
});
watch([search, filtroTipo, soloConSaldo, fechaInicio, fechaFin], tabla.reiniciarPagina);

// Cumpleaños en los próximos 30 días.
const cumpleaneros = computed(() =>
    props.clientes
        .map((c) => ({ ...c, dias: diasParaCumple(c.fecha_nacimiento) }))
        .filter((c) => c.dias !== null && c.dias <= 30)
        .sort((a, b) => a.dias - b.dias)
);
const textoDias = (d) => (d === 0 ? 'hoy' : d === 1 ? 'mañana' : `en ${d} días`);

const saldoTotal = computed(() => props.clientes.reduce((s, c) => s + aNumero(c.saldo_pendiente), 0));

const openModal = (cliente = null, viewMode = false) => {
    isViewMode.value = viewMode;
    form.clearErrors();
    if (cliente) {
        editingCliente.value = cliente;
        form.id = cliente.id;
        form.nombre = cliente.nombre;
        form.email = cliente.email ?? '';
        form.telefono = cliente.telefono ?? '';
        form.tipo_cliente = cliente.tipo_cliente ?? 'consumidor_final';
        form.fecha_nacimiento = cliente.fecha_nacimiento ?? '';
        form.preferencias = cliente.preferencias ?? '';
        form.notas = cliente.notas ?? '';
        form.descuento_habitual = aNumero(cliente.descuento_habitual);
        form.dias_credito = cliente.dias_credito ?? 0;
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
    form.transform((d) => ({
        ...d,
        fecha_nacimiento: d.fecha_nacimiento || null,
        preferencias: d.preferencias || null,
        notas: d.notas || null,
    }));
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
            { clave: 'tipo', titulo: 'Tipo de cliente', ancho: 20 },
            { clave: 'email', titulo: 'Correo electrónico', ancho: 32 },
            { clave: 'telefono', titulo: 'Teléfono', ancho: 14, alinear: 'center' },
            { clave: 'cumple', titulo: 'Cumpleaños', ancho: 13, alinear: 'center' },
            { clave: 'descuento', titulo: 'Descuento habitual', formato: 'porcentaje', ancho: 16 },
            { clave: 'credito', titulo: 'Días de crédito', formato: 'entero', ancho: 14 },
            { clave: 'preferencias', titulo: 'Preferencias / alergias', ancho: 34 },
            { clave: 'notas', titulo: 'Notas internas', ancho: 34 },
            { clave: 'ventas', titulo: 'Ventas', formato: 'entero', ancho: 10, total: true },
            { clave: 'comprado', titulo: 'Total comprado', formato: 'moneda', ancho: 16, total: true },
            { clave: 'saldo', titulo: 'Saldo pendiente', formato: 'moneda', ancho: 16, total: true },
        ],
        filas: tabla.ordenadas.value.map((c) => ({
            nombre: c.nombre,
            tipo: TIPOS_CLIENTE[c.tipo_cliente] ?? c.tipo_cliente,
            email: c.email ?? '',
            telefono: c.telefono,
            cumple: c.fecha_nacimiento ? formatoCumple(c.fecha_nacimiento) : '',
            descuento: aNumero(c.descuento_habitual),
            credito: c.dias_credito ?? 0,
            preferencias: c.preferencias ?? '',
            notas: c.notas ?? '',
            ventas: c.ventas_count ?? 0,
            comprado: aNumero(c.total_comprado),
            saldo: aNumero(c.saldo_pendiente),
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
                    <div v-if="cumpleaneros.length" class="mb-4 rounded-md border border-pink-200 bg-pink-50 px-4 py-3 text-sm text-pink-900">
                        🎂 <strong>Cumpleaños próximos:</strong>
                        <span v-for="(c, i) in cumpleaneros" :key="c.id">
                            {{ i ? ' · ' : ' ' }}{{ c.nombre }} ({{ formatoCumple(c.fecha_nacimiento) }}, {{ textoDias(c.dias) }})
                        </span>
                    </div>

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

                    <div class="mb-4 grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                        <input v-model="search" type="text" placeholder="Buscar nombre, email, teléfono o preferencia..."
                            :class="input" class="!mt-0 md:col-span-2" />
                        <select v-model="filtroTipo" :class="input" class="!mt-0">
                            <option value="">Todos los tipos</option>
                            <option v-for="(etiqueta, clave) in TIPOS_CLIENTE" :key="clave" :value="clave">{{ etiqueta }}</option>
                        </select>
                        <label class="text-sm text-gray-600">Creado desde
                            <input v-model="fechaInicio" type="date" :class="input" />
                        </label>
                        <label class="text-sm text-gray-600">Creado hasta
                            <input v-model="fechaFin" type="date" :min="fechaInicio || undefined" :class="input" />
                        </label>
                    </div>
                    <label class="mb-4 flex items-center gap-2 text-sm text-gray-600">
                        <input v-model="soloConSaldo" type="checkbox" class="rounded border-gray-300 text-indigo-600" />
                        Solo clientes con saldo pendiente
                        <span v-if="saldoTotal > 0" class="text-red-700 font-semibold">(por cobrar: {{ formatoMoneda(saldoTotal) }})</span>
                    </label>

                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-100 text-gray-600 uppercase text-sm leading-normal">
                                    <th v-for="col in columnas" :key="col.clave" @click="tabla.changeSort(col.clave)"
                                        class="py-3 px-4 text-left cursor-pointer select-none">
                                        {{ col.etiqueta }}
                                        <span v-if="tabla.sortColumn.value === col.clave">
                                            {{ tabla.sortDirection.value === 'asc' ? '▲' : '▼' }}
                                        </span>
                                    </th>
                                    <th class="py-3 px-4 text-center">Acciones</th>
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
                                    <td class="py-3 px-4 text-left whitespace-nowrap">
                                        {{ cliente.nombre }}
                                        <span v-if="cliente.preferencias" class="ml-1" title="Tiene preferencias o alergias">⚠</span>
                                    </td>
                                    <td class="py-3 px-4 text-left whitespace-nowrap">
                                        <span class="px-2 py-1 rounded-full text-xs font-semibold" :class="colorTipo(cliente.tipo_cliente)">
                                            {{ TIPOS_CLIENTE[cliente.tipo_cliente] ?? cliente.tipo_cliente }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-left whitespace-nowrap">{{ cliente.telefono }}</td>
                                    <td class="py-3 px-4 text-left whitespace-nowrap">{{ formatoCumple(cliente.fecha_nacimiento) }}</td>
                                    <td class="py-3 px-4 text-left whitespace-nowrap">{{ cliente.ventas_count ?? 0 }}</td>
                                    <td class="py-3 px-4 text-left whitespace-nowrap">{{ formatoMoneda(cliente.total_comprado) }}</td>
                                    <td class="py-3 px-4 text-left whitespace-nowrap"
                                        :class="aNumero(cliente.saldo_pendiente) > 0 ? 'text-red-700 font-semibold' : ''">
                                        {{ aNumero(cliente.saldo_pendiente) > 0 ? formatoMoneda(cliente.saldo_pendiente) : '—' }}
                                    </td>
                                    <td class="py-3 px-4 text-center">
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

        <JetDialogModal :show="showModal" @close="closeModal" max-width="3xl">
            <template #title>
                {{ isViewMode ? "Ver Cliente" : form.id ? "Editar Cliente" : "Agregar Cliente" }}
            </template>

            <template #content>
                <form @submit.prevent="submitForm" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <JetInputLabel for="nombre" value="Nombre *" />
                        <input id="nombre" v-model="form.nombre" type="text" maxlength="255" :class="input" :disabled="isViewMode" required />
                        <JetInputError :message="form.errors.nombre" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="tipo_cliente" value="Tipo de cliente *" />
                        <select id="tipo_cliente" v-model="form.tipo_cliente" :class="input" :disabled="isViewMode">
                            <option v-for="(etiqueta, clave) in TIPOS_CLIENTE" :key="clave" :value="clave">{{ etiqueta }}</option>
                        </select>
                        <JetInputError :message="form.errors.tipo_cliente" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="email" value="Email (opcional)" />
                        <input id="email" v-model="form.email" type="email" maxlength="255" :class="input" :disabled="isViewMode" />
                        <JetInputError :message="form.errors.email" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="telefono" value="Teléfono *" />
                        <input id="telefono" v-model="form.telefono" type="tel" maxlength="20" :class="input" :disabled="isViewMode" required />
                        <JetInputError :message="form.errors.telefono" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="nacimiento" value="Fecha de cumpleaños" />
                        <input id="nacimiento" v-model="form.fecha_nacimiento" type="date" max="9999-12-31" :class="input" :disabled="isViewMode" />
                        <JetInputError :message="form.errors.fecha_nacimiento" class="mt-2" />
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <JetInputLabel for="descuento" value="Descuento habitual (%)" />
                            <input id="descuento" v-model="form.descuento_habitual" type="number" min="0" max="100" step="0.01" :class="input" :disabled="isViewMode" />
                            <JetInputError :message="form.errors.descuento_habitual" class="mt-2" />
                        </div>
                        <div>
                            <JetInputLabel for="credito" value="Días de crédito" />
                            <input id="credito" v-model="form.dias_credito" type="number" min="0" max="365" step="1" :class="input" :disabled="isViewMode" />
                            <JetInputError :message="form.errors.dias_credito" class="mt-2" />
                        </div>
                    </div>
                    <p class="sm:col-span-2 -mt-2 text-xs text-gray-500">
                        El descuento habitual se sugiere automáticamente al vender a este cliente (por ejemplo, 15% a revendedores);
                        los días de crédito calculan la fecha de vencimiento de sus ventas a crédito.
                    </p>
                    <div class="sm:col-span-2">
                        <JetInputLabel for="preferencias" value="Preferencias o alergias" />
                        <textarea id="preferencias" v-model="form.preferencias" rows="2" maxlength="1000" :class="input" :disabled="isViewMode"
                            placeholder="Ej.: sin lactosa, alérgico a frutos secos, prefiere chocolate 70%"></textarea>
                        <JetInputError :message="form.errors.preferencias" class="mt-2" />
                    </div>
                    <div class="sm:col-span-2">
                        <JetInputLabel for="notas" value="Notas internas" />
                        <textarea id="notas" v-model="form.notas" rows="2" maxlength="2000" :class="input" :disabled="isViewMode"
                            placeholder="Contexto para el equipo: horarios de entrega, contacto, acuerdos..."></textarea>
                        <JetInputError :message="form.errors.notas" class="mt-2" />
                    </div>

                    <div v-if="editingCliente" class="sm:col-span-2 text-sm text-gray-600">
                        <p><strong>Ventas registradas:</strong> {{ editingCliente.ventas_count ?? 0 }}
                            · <strong>Total comprado:</strong> {{ formatoMoneda(editingCliente.total_comprado) }}
                            · <strong>Saldo pendiente:</strong> {{ formatoMoneda(editingCliente.saldo_pendiente) }}</p>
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
