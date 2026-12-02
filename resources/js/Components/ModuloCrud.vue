<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import JetDialogModal from '@/Components/DialogModal.vue';
import JetSecondaryButton from '@/Components/SecondaryButton.vue';
import JetInputLabel from '@/Components/InputLabel.vue';
import JetInputError from '@/Components/InputError.vue';
import Paginacion from '@/Components/Paginacion.vue';
import ExportarMenu from '@/Components/ExportarMenu.vue';
import { useTabla } from '@/utils/useTabla';

/**
 * Listado + formulario modal reutilizable (búsqueda, filtros, orden, paginación, exportar).
 *
 * columnas: [{ clave, etiqueta, texto?: (fila) => string, badge?: (fila) => { texto, clase }, clase?: (fila) => string, orden?: (fila) => valor }]
 * campos:   [{ clave, etiqueta, tipo, opciones?: [{ valor, etiqueta }], requerido?, completo?, paso?, min?, max?, ayuda?, placeholder?, soloAlCrear? }]
 * filtros:  [{ etiqueta, opciones: [{ valor, etiqueta }], prueba: (fila, valor) => boolean }]  (en modo servidor: { clave } en lugar de prueba)
 *
 * Modo servidor: pasa `listado` (useListadoServidor) y `filas` = la página actual; la búsqueda, los filtros, el orden
 * y la paginación los resuelve el servidor y `hojas` debe traer las filas con listado.todasLasFilas().
 */
const props = defineProps({
    filas: { type: Array, default: () => [] },
    columnas: { type: Array, required: true },
    campos: { type: Array, required: true },
    inicial: { type: Object, required: true },
    rutas: { type: Object, required: true }, // { store, update, destroy } (nombres de ruta)
    singular: { type: String, required: true },
    buscar: { type: Function, default: null },
    buscarPlaceholder: { type: String, default: 'Buscar...' },
    filtros: { type: Array, default: () => [] },
    hojas: { type: Function, default: null },
    archivo: { type: String, default: 'listado' },
    confirmar: { type: Function, default: (fila) => '¿Eliminar este registro?' },
    ordenInicial: { type: Object, default: () => ({ orden: 'id', direccion: 'desc' }) },
    vacio: { type: String, default: 'Aún no hay registros.' },
    anchoModal: { type: String, default: '2xl' },
    listado: { type: Object, default: null },
});

const input = 'mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm';
const boton = 'inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:ring focus:ring-gray-300 disabled:opacity-25 transition';

const showModal = ref(false);
const search = ref('');
const valoresFiltro = ref(props.filtros.map(() => ''));

const form = useForm({ id: null, ...props.inicial });

const filtradas = computed(() => {
    const texto = search.value.trim().toLowerCase();
    return props.filas.filter((f) =>
        (!texto || !props.buscar || props.buscar(f).toLowerCase().includes(texto)) &&
        props.filtros.every((flt, i) => !valoresFiltro.value[i] || flt.prueba(f, valoresFiltro.value[i]))
    );
});

const columnasOrden = Object.fromEntries(props.columnas.filter((c) => c.orden).map((c) => [c.clave, c.orden]));
const tabla = props.listado
    ? props.listado.tabla
    : useTabla(filtradas, { orden: props.ordenInicial.orden, direccion: props.ordenInicial.direccion, columnas: columnasOrden });
watch([search, valoresFiltro], tabla.reiniciarPagina, { deep: true });

// En modo servidor el texto y los filtros viven en listado.f; en modo cliente, en refs locales.
const busqueda = computed({
    get: () => (props.listado ? props.listado.f.search : search.value),
    set: (v) => { if (props.listado) props.listado.f.search = v; else search.value = v; },
});
const filtroGet = (i, flt) => (props.listado ? props.listado.f[flt.clave] : valoresFiltro.value[i]);
const filtroSet = (i, flt, v) => { if (props.listado) props.listado.f[flt.clave] = v; else valoresFiltro.value[i] = v; };
const totalRegistros = computed(() => (props.listado ? props.listado.registros.value : filtradas.value.length));
const hayFiltros = computed(() => (props.listado ? props.listado.filtrosActivos.value : props.filas.length > 0));

const abrir = (fila = null) => {
    form.clearErrors();
    if (fila) {
        form.id = fila.id;
        for (const c of props.campos) form[c.clave] = fila[c.clave] ?? (c.tipo === 'checkbox' ? false : '');
    } else {
        form.reset();
    }
    showModal.value = true;
};

const cerrar = () => {
    showModal.value = false;
    form.reset();
    form.clearErrors();
};

const guardar = () => {
    form.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v])));
    const opciones = { preserveScroll: true, onSuccess: cerrar };
    if (form.id) form.put(route(props.rutas.update, form.id), opciones);
    else form.post(route(props.rutas.store), opciones);
};

const eliminar = (fila) => {
    if (confirm(props.confirmar(fila))) router.delete(route(props.rutas.destroy, fila.id), { preserveScroll: true });
};

const valorCelda = (fila, col) => (col.texto ? col.texto(fila) : fila[col.clave] ?? '—');

defineExpose({ abrir, tabla, filtradas });
</script>

<template>
    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                <slot name="arriba" />

                <div class="mb-4 flex justify-between gap-2 flex-wrap">
                    <button type="button" :class="boton" @click="abrir()">Agregar {{ singular }}</button>
                    <ExportarMenu v-if="hojas" :hojas="hojas" :archivo="archivo" :disabled="!totalRegistros" />
                </div>

                <div class="mb-4 grid grid-cols-1 md:grid-cols-4 gap-3">
                    <input v-if="buscar || listado" v-model="busqueda" type="text" :placeholder="buscarPlaceholder" :class="input" class="!mt-0 md:col-span-2" />
                    <select v-for="(flt, i) in filtros" :key="i" :value="filtroGet(i, flt)" @change="filtroSet(i, flt, $event.target.value)" :class="input" class="!mt-0">
                        <option value="">{{ flt.etiqueta }}</option>
                        <option v-for="o in flt.opciones" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option>
                    </select>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="bg-gray-100 text-gray-600 uppercase text-sm leading-normal">
                                <th v-for="col in columnas" :key="col.clave" @click="tabla.changeSort(col.clave)"
                                    class="py-3 px-4 text-left cursor-pointer select-none">
                                    {{ col.etiqueta }}
                                    <span v-if="tabla.sortColumn.value === col.clave">{{ tabla.sortDirection.value === 'asc' ? '▲' : '▼' }}</span>
                                </th>
                                <th class="py-3 px-4 text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="text-gray-600 text-sm font-light">
                            <tr v-if="!tabla.paginadas.value.length">
                                <td :colspan="columnas.length + 1" class="py-8 text-center text-gray-500">
                                    {{ hayFiltros ? 'Ningún registro coincide con los filtros.' : vacio }}
                                </td>
                            </tr>
                            <tr v-for="fila in tabla.paginadas.value" :key="fila.id" class="border-b border-gray-200 hover:bg-gray-100">
                                <td v-for="col in columnas" :key="col.clave" class="py-3 px-4 text-left" :class="col.clase ? col.clase(fila) : 'whitespace-nowrap'">
                                    <span v-if="col.badge" class="px-2 py-1 rounded-full text-xs font-semibold" :class="col.badge(fila).clase">{{ col.badge(fila).texto }}</span>
                                    <template v-else>{{ valorCelda(fila, col) }}</template>
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <div class="flex justify-center">
                                        <button type="button" title="Editar" @click="abrir(fila)" class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                            </svg>
                                        </button>
                                        <button type="button" title="Eliminar" @click="eliminar(fila)" class="w-4 mr-2 transform hover:text-red-500 hover:scale-110">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                        <slot name="pie-tabla" :filas="filtradas" />
                    </table>
                </div>

                <Paginacion :pagina="tabla.currentPage.value" :total="tabla.totalPages.value" :registros="totalRegistros" @cambiar="tabla.irAPagina" />
                <slot name="abajo" />
            </div>
        </div>

        <JetDialogModal :show="showModal" @close="cerrar" :max-width="anchoModal">
            <template #title>{{ form.id ? 'Editar' : 'Agregar' }} {{ singular }}</template>
            <template #content>
                <form @submit.prevent="guardar" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <template v-for="c in campos" :key="c.clave">
                        <div v-if="!c.soloAlCrear || !form.id" :class="c.completo || c.tipo === 'textarea' || c.tipo === 'checkbox' ? 'sm:col-span-2' : ''">
                            <label v-if="c.tipo === 'checkbox'" class="flex items-center gap-2 text-sm text-gray-700">
                                <input v-model="form[c.clave]" type="checkbox" class="rounded border-gray-300 text-indigo-600" />
                                {{ c.etiqueta }}
                            </label>
                            <template v-else>
                                <JetInputLabel :for="`campo-${c.clave}`" :value="c.etiqueta + (c.requerido ? ' *' : '')" />
                                <select v-if="c.tipo === 'select'" :id="`campo-${c.clave}`" v-model="form[c.clave]" :class="input" :required="c.requerido">
                                    <option value="">{{ c.vacio ?? 'Selecciona...' }}</option>
                                    <option v-for="o in c.opciones" :key="o.valor" :value="o.valor">{{ o.etiqueta }}</option>
                                </select>
                                <textarea v-else-if="c.tipo === 'textarea'" :id="`campo-${c.clave}`" v-model="form[c.clave]" rows="2" :class="input" :placeholder="c.placeholder" maxlength="1000"></textarea>
                                <input v-else :id="`campo-${c.clave}`" v-model="form[c.clave]" :type="c.tipo ?? 'text'" :class="input" :required="c.requerido"
                                    :step="c.paso" :min="c.min" :max="c.max" :placeholder="c.placeholder" :list="c.lista" />
                                <p v-if="c.ayuda" class="mt-1 text-xs text-gray-500">{{ c.ayuda }}</p>
                                <JetInputError :message="form.errors[c.clave]" class="mt-2" />
                            </template>
                        </div>
                    </template>
                </form>
            </template>
            <template #footer>
                <JetSecondaryButton @click="cerrar">Cancelar</JetSecondaryButton>
                <button type="button" class="ml-3" :class="boton" :disabled="form.processing" @click="guardar">
                    {{ form.id ? 'Actualizar' : 'Guardar' }}
                </button>
            </template>
        </JetDialogModal>
    </div>
</template>
