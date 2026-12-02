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
import { aNumero, formatoMoneda, formatoFecha, hoyISO, descargarLibro } from '@/utils/formato';

const props = defineProps({
    cupones: { type: Array, default: () => [] },
});

const input = 'mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm';

const showModal = ref(false);
const search = ref('');
const filtroEstado = ref('');

const columnas = [
    { clave: 'codigo', etiqueta: 'Código' },
    { clave: 'descripcion', etiqueta: 'Descripción' },
    { clave: 'valor', etiqueta: 'Descuento' },
    { clave: 'monto_minimo', etiqueta: 'Compra mínima' },
    { clave: 'vigente_hasta', etiqueta: 'Vigencia' },
    { clave: 'usos', etiqueta: 'Usos' },
    { clave: 'estado', etiqueta: 'Estado' },
];

const estadoDe = (c) => {
    if (!c.activo) return 'Inactivo';
    const hoy = hoyISO();
    if (c.vigente_hasta && hoy > c.vigente_hasta) return 'Vencido';
    if (c.vigente_desde && hoy < c.vigente_desde) return 'Programado';
    if (c.usos_maximos !== null && c.usos >= c.usos_maximos) return 'Agotado';
    return 'Activo';
};

const colorEstado = (e) => ({
    Activo: 'bg-green-100 text-green-800',
    Programado: 'bg-blue-100 text-blue-800',
    Vencido: 'bg-red-100 text-red-800',
    Agotado: 'bg-yellow-100 text-yellow-800',
    Inactivo: 'bg-gray-200 text-gray-700',
}[e]);

const descuentoTexto = (c) => (c.tipo === 'porcentaje' ? `${aNumero(c.valor)}%` : formatoMoneda(c.valor));
const vigenciaTexto = (c) => {
    if (!c.vigente_desde && !c.vigente_hasta) return 'Sin límite';
    return `${c.vigente_desde ? formatoFecha(c.vigente_desde) : '…'} – ${c.vigente_hasta ? formatoFecha(c.vigente_hasta) : '…'}`;
};
const usosTexto = (c) => (c.usos_maximos !== null ? `${c.usos} / ${c.usos_maximos}` : `${c.usos}`);

const form = useForm({
    id: null,
    codigo: '',
    descripcion: '',
    tipo: 'porcentaje',
    valor: '',
    monto_minimo: 0,
    usos_maximos: '',
    vigente_desde: '',
    vigente_hasta: '',
    activo: true,
});

const filtrados = computed(() => {
    const texto = search.value.trim().toLowerCase();
    return props.cupones.filter((c) =>
        (!texto || c.codigo.toLowerCase().includes(texto) || c.descripcion?.toLowerCase().includes(texto)) &&
        (!filtroEstado.value || estadoDe(c) === filtroEstado.value)
    );
});

const tabla = useTabla(filtrados, {
    orden: 'codigo',
    columnas: { estado: estadoDe },
});
watch([search, filtroEstado], tabla.reiniciarPagina);

const openModal = (cupon = null) => {
    form.clearErrors();
    if (cupon) {
        form.id = cupon.id;
        form.codigo = cupon.codigo;
        form.descripcion = cupon.descripcion ?? '';
        form.tipo = cupon.tipo;
        form.valor = cupon.valor;
        form.monto_minimo = cupon.monto_minimo;
        form.usos_maximos = cupon.usos_maximos ?? '';
        form.vigente_desde = cupon.vigente_desde ?? '';
        form.vigente_hasta = cupon.vigente_hasta ?? '';
        form.activo = cupon.activo;
    } else {
        form.reset();
    }
    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    const opciones = { preserveScroll: true, onSuccess: () => closeModal() };
    form.transform((d) => ({
        ...d,
        usos_maximos: d.usos_maximos === '' ? null : d.usos_maximos,
        vigente_desde: d.vigente_desde || null,
        vigente_hasta: d.vigente_hasta || null,
    }));
    if (form.id) {
        form.put(route('cupones.update', form.id), opciones);
    } else {
        form.post(route('cupones.store'), opciones);
    }
};

const deleteCupon = (cupon) => {
    if (confirm(`¿Eliminar el cupón "${cupon.codigo}"?`)) {
        router.delete(route('cupones.destroy', cupon.id), { preserveScroll: true });
    }
};

const exportCupones = () => {
    descargarLibro([{
        nombre: 'Cupones',
        titulo: 'Chocolatería · Cupones de descuento',
        columnas: [
            { clave: 'codigo', titulo: 'Código', ancho: 18 },
            { clave: 'descripcion', titulo: 'Descripción', ancho: 36 },
            { clave: 'descuento', titulo: 'Descuento', ancho: 14, alinear: 'center' },
            { clave: 'minimo', titulo: 'Compra mínima', formato: 'moneda', ancho: 16 },
            { clave: 'vigencia', titulo: 'Vigencia', ancho: 26, alinear: 'center' },
            { clave: 'usos', titulo: 'Usos', formato: 'entero', ancho: 10, total: true },
            { clave: 'limite', titulo: 'Límite de usos', ancho: 16, alinear: 'center' },
            { clave: 'estado', titulo: 'Estado', ancho: 14, alinear: 'center' },
        ],
        filas: tabla.ordenadas.value.map((c) => ({
            codigo: c.codigo,
            descripcion: c.descripcion ?? '',
            descuento: descuentoTexto(c),
            minimo: aNumero(c.monto_minimo),
            vigencia: vigenciaTexto(c),
            usos: c.usos,
            limite: c.usos_maximos ?? 'Sin límite',
            estado: estadoDe(c),
        })),
    }], 'cupones.xlsx');
};
</script>

<template>
    <AppLayout title="Cupones">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Cupones de descuento</h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                    <div class="mb-4 flex justify-between">
                        <button type="button" @click="openModal()"
                            class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 transition">
                            Agregar Cupón
                        </button>
                        <button type="button" @click="exportCupones" :disabled="!filtrados.length"
                            class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:text-gray-500 disabled:opacity-25 transition">
                            Exportar Cupones
                        </button>
                    </div>

                    <div class="mb-4 grid grid-cols-1 md:grid-cols-3 gap-4">
                        <input v-model="search" type="text" placeholder="Buscar por código o descripción..." :class="input" class="!mt-0" />
                        <select v-model="filtroEstado" :class="input" class="!mt-0">
                            <option value="">Todos los estados</option>
                            <option v-for="e in ['Activo', 'Programado', 'Vencido', 'Agotado', 'Inactivo']" :key="e" :value="e">{{ e }}</option>
                        </select>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-100 text-gray-600 uppercase text-sm leading-normal">
                                    <th v-for="col in columnas" :key="col.clave" @click="tabla.changeSort(col.clave)"
                                        class="py-3 px-6 text-left cursor-pointer select-none">
                                        {{ col.etiqueta }}
                                        <span v-if="tabla.sortColumn.value === col.clave">{{ tabla.sortDirection.value === 'asc' ? '▲' : '▼' }}</span>
                                    </th>
                                    <th class="py-3 px-6 text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="text-gray-600 text-sm font-light">
                                <tr v-if="!tabla.paginadas.value.length">
                                    <td :colspan="columnas.length + 1" class="py-8 text-center text-gray-500">
                                        {{ cupones.length ? 'Ningún cupón coincide con los filtros.' : 'Aún no hay cupones. Crea el primero con "Agregar Cupón".' }}
                                    </td>
                                </tr>
                                <tr v-for="cupon in tabla.paginadas.value" :key="cupon.id" class="border-b border-gray-200 hover:bg-gray-100">
                                    <td class="py-3 px-6 text-left whitespace-nowrap font-mono font-semibold">{{ cupon.codigo }}</td>
                                    <td class="py-3 px-6 text-left">{{ cupon.descripcion || '—' }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ descuentoTexto(cupon) }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ aNumero(cupon.monto_minimo) > 0 ? formatoMoneda(cupon.monto_minimo) : '—' }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ vigenciaTexto(cupon) }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">{{ usosTexto(cupon) }}</td>
                                    <td class="py-3 px-6 text-left whitespace-nowrap">
                                        <span class="px-2 py-1 rounded-full text-xs font-semibold" :class="colorEstado(estadoDe(cupon))">{{ estadoDe(cupon) }}</span>
                                    </td>
                                    <td class="py-3 px-6 text-center">
                                        <div class="flex item-center justify-center">
                                            <button type="button" title="Editar" @click="openModal(cupon)" class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                                </svg>
                                            </button>
                                            <button type="button" title="Eliminar" @click="deleteCupon(cupon)" class="w-4 mr-2 transform hover:text-red-500 hover:scale-110">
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
                        :registros="filtrados.length" @cambiar="tabla.irAPagina" />
                </div>
            </div>
        </div>

        <JetDialogModal :show="showModal" @close="closeModal">
            <template #title>{{ form.id ? 'Editar Cupón' : 'Agregar Cupón' }}</template>
            <template #content>
                <form @submit.prevent="submitForm" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <JetInputLabel for="codigo" value="Código *" />
                        <input id="codigo" v-model="form.codigo" type="text" maxlength="40" :class="input" class="uppercase" placeholder="CUMPLE10" required />
                        <JetInputError :message="form.errors.codigo" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="descripcion" value="Descripción" />
                        <input id="descripcion" v-model="form.descripcion" type="text" maxlength="255" :class="input" placeholder="Promoción de cumpleaños" />
                        <JetInputError :message="form.errors.descripcion" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="tipo" value="Tipo de descuento *" />
                        <select id="tipo" v-model="form.tipo" :class="input">
                            <option value="porcentaje">Porcentaje (%)</option>
                            <option value="monto">Monto fijo (Q)</option>
                        </select>
                        <JetInputError :message="form.errors.tipo" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="valor" :value="form.tipo === 'porcentaje' ? 'Porcentaje *' : 'Monto en Q *'" />
                        <input id="valor" v-model="form.valor" type="number" min="0.01" step="0.01" :max="form.tipo === 'porcentaje' ? 100 : undefined" :class="input" required />
                        <JetInputError :message="form.errors.valor" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="minimo" value="Compra mínima (Q)" />
                        <input id="minimo" v-model="form.monto_minimo" type="number" min="0" step="0.01" :class="input" />
                        <JetInputError :message="form.errors.monto_minimo" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="usos" value="Límite de usos (vacío = ilimitado)" />
                        <input id="usos" v-model="form.usos_maximos" type="number" min="1" step="1" :class="input" />
                        <JetInputError :message="form.errors.usos_maximos" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="desde" value="Vigente desde" />
                        <input id="desde" v-model="form.vigente_desde" type="date" :class="input" />
                        <JetInputError :message="form.errors.vigente_desde" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="hasta" value="Vigente hasta" />
                        <input id="hasta" v-model="form.vigente_hasta" type="date" :min="form.vigente_desde || undefined" :class="input" />
                        <JetInputError :message="form.errors.vigente_hasta" class="mt-2" />
                    </div>
                    <label class="flex items-center gap-2 text-sm text-gray-700 sm:col-span-2">
                        <input v-model="form.activo" type="checkbox" class="rounded border-gray-300 text-indigo-600" />
                        Cupón activo
                    </label>
                </form>
            </template>
            <template #footer>
                <JetSecondaryButton @click="closeModal">Cancelar</JetSecondaryButton>
                <button type="button" :disabled="form.processing" @click="submitForm"
                    class="ml-3 inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 disabled:opacity-25 transition">
                    {{ form.id ? 'Actualizar' : 'Guardar' }}
                </button>
            </template>
        </JetDialogModal>
    </AppLayout>
</template>
