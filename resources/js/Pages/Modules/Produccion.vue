<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import JetDialogModal from '@/Components/DialogModal.vue';
import JetSecondaryButton from '@/Components/SecondaryButton.vue';
import JetInputLabel from '@/Components/InputLabel.vue';
import JetInputError from '@/Components/InputError.vue';
import ExportarMenu from '@/Components/ExportarMenu.vue';
import Paginacion from '@/Components/Paginacion.vue';
import { useTabla } from '@/utils/useTabla';
import { aNumero, formatoMoneda, formatoNumero, formatoFecha, hoyISO, textoCantidad } from '@/utils/formato';

const props = defineProps({
    producciones: { type: Array, default: () => [] },
    productos: { type: Array, default: () => [] },
    lotes: { type: Object, default: () => ({ lotes: [], sinLote: [] }) },
    lotesMaterias: { type: Array, default: () => [] },
});

const input = 'mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm';
const boton = 'inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 disabled:opacity-25 transition';

const pestana = ref('lotes');
const showModal = ref(false);

const form = useForm({ producto_id: '', cantidad: 1, fecha: hoyISO(), lote: '', fecha_vencimiento: '', notas: '' });

const producto = computed(() => props.productos.find((p) => p.id === form.producto_id));

// Materia prima que se gastaría y si alcanza.
const necesidades = computed(() => {
    if (!producto.value) return [];
    return (producto.value.materias_primas ?? []).map((mp) => {
        const necesaria = aNumero(mp.pivot.cantidad_por_unidad) * aNumero(form.cantidad);
        return { ...mp, necesaria, alcanza: aNumero(mp.cantidadDisponible) + 0.0001 >= necesaria, costo: necesaria * aNumero(mp.costoUnitario) };
    });
});
const costoTotal = computed(() => necesidades.value.reduce((s, n) => s + n.costo, 0));
const todoAlcanza = computed(() => necesidades.value.length > 0 && necesidades.value.every((n) => n.alcanza));

const sumarDias = (iso, dias) => {
    const [a, m, d] = iso.split('-').map(Number);
    const f = new Date(a, m - 1, d + dias);
    return `${f.getFullYear()}-${String(f.getMonth() + 1).padStart(2, '0')}-${String(f.getDate()).padStart(2, '0')}`;
};
const vencimientoSugerido = computed(() => (producto.value?.vida_util_dias && form.fecha ? sumarDias(form.fecha, producto.value.vida_util_dias) : ''));

const abrir = () => {
    form.reset();
    form.clearErrors();
    form.fecha = hoyISO();
    showModal.value = true;
};
const cerrar = () => { showModal.value = false; form.reset(); form.clearErrors(); };

const guardar = () => {
    form.transform((d) => ({ ...d, lote: d.lote || null, fecha_vencimiento: d.fecha_vencimiento || null, notas: d.notas || null }))
        .post(route('produccion.store'), { preserveScroll: true, onSuccess: cerrar });
};

const anular = (p) => {
    if (confirm(`¿Anular la producción de ${p.cantidad} × ${p.producto?.nombre} (lote ${p.lote})? Se devolverá la materia prima y se restarán las unidades.`)) {
        router.delete(route('produccion.destroy', p.id), { preserveScroll: true });
    }
};

// ---- Lotes ----
const ESTADOS = {
    vencido: { texto: 'Vencido', clase: 'bg-red-100 text-red-800' },
    por_vencer: { texto: 'Por vencer', clase: 'bg-amber-100 text-amber-800' },
    vigente: { texto: 'Vigente', clase: 'bg-green-100 text-green-800' },
    sin_vencimiento: { texto: 'Sin vencimiento', clase: 'bg-gray-100 text-gray-700' },
};
const textoDias = (l) => (l.dias === null ? '—' : l.dias < 0 ? `hace ${Math.abs(l.dias)} d` : l.dias === 0 ? 'hoy' : `${l.dias} d`);

const todosLotes = computed(() => [...props.lotes.lotes, ...props.lotesMaterias].sort((a, b) => (a.vence ?? '9999') < (b.vence ?? '9999') ? -1 : 1));
const alertas = computed(() => todosLotes.value.filter((l) => l.estado === 'vencido' || l.estado === 'por_vencer'));

// ---- Historial ----
const buscar = ref('');
const filtradas = computed(() => {
    const t = buscar.value.trim().toLowerCase();
    return props.producciones.filter((p) => !t || `${p.producto?.nombre} ${p.lote}`.toLowerCase().includes(t));
});
const tabla = useTabla(filtradas, { orden: 'fecha', direccion: 'desc', columnas: { producto: (p) => p.producto?.nombre } });
watch(buscar, tabla.reiniciarPagina);

const hojas = () => [
    {
        nombre: 'Lotes en existencia',
        titulo: 'Chocolatería · Lotes en existencia y vencimientos',
        columnas: [
            { clave: 'tipo', titulo: 'Tipo', ancho: 15 },
            { clave: 'nombre', titulo: 'Producto / materia prima', ancho: 34 },
            { clave: 'lote', titulo: 'Lote', ancho: 18, alinear: 'center' },
            { clave: 'fecha', titulo: 'Producido / comprado', ancho: 20, alinear: 'center' },
            { clave: 'vence', titulo: 'Vence', ancho: 13, alinear: 'center' },
            { clave: 'dias', titulo: 'Días restantes', formato: 'entero', ancho: 15 },
            { clave: 'restante', titulo: 'En existencia', formato: 'numero', ancho: 15 },
            { clave: 'unidad', titulo: 'Unidad', ancho: 11, alinear: 'center' },
            { clave: 'estado', titulo: 'Estado', ancho: 15, alinear: 'center' },
        ],
        filas: todosLotes.value.map((l) => ({
            tipo: l.tipo === 'producto' ? 'Producto' : 'Materia prima', nombre: l.nombre, lote: l.lote, fecha: formatoFecha(l.fecha),
            vence: l.vence ? formatoFecha(l.vence) : '', dias: l.dias ?? '', restante: l.restante, unidad: l.unidad, estado: ESTADOS[l.estado].texto,
        })),
    },
    {
        nombre: 'Producciones',
        titulo: 'Chocolatería · Historial de producción',
        columnas: [
            { clave: 'fecha', titulo: 'Fecha', ancho: 13, alinear: 'center' },
            { clave: 'producto', titulo: 'Producto', ancho: 34 },
            { clave: 'lote', titulo: 'Lote', ancho: 18, alinear: 'center' },
            { clave: 'cantidad', titulo: 'Cantidad', formato: 'entero', ancho: 12, total: true },
            { clave: 'vence', titulo: 'Vence', ancho: 13, alinear: 'center' },
            { clave: 'costo', titulo: 'Costo de materia', formato: 'moneda', ancho: 17, total: true },
            { clave: 'unitario', titulo: 'Costo por unidad', formato: 'moneda', ancho: 17 },
            { clave: 'usuario', titulo: 'Registró', ancho: 20 },
        ],
        filas: tabla.ordenadas.value.map((p) => ({
            fecha: formatoFecha(p.fecha), producto: p.producto?.nombre ?? '', lote: p.lote, cantidad: p.cantidad,
            vence: p.fecha_vencimiento ? formatoFecha(p.fecha_vencimiento) : '', costo: aNumero(p.costo_materia),
            unitario: p.cantidad ? Math.round(aNumero(p.costo_materia) / p.cantidad * 100) / 100 : 0, usuario: p.usuario?.name ?? '',
        })),
    },
];
</script>

<template>
    <AppLayout title="Producción y lotes">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Producción y lotes</h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                    <div v-if="alertas.length" class="mb-4 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <strong>⚠ {{ alertas.length }} lote(s) vencidos o por vencer:</strong>
                        <span v-for="(l, i) in alertas.slice(0, 6)" :key="i">
                            {{ i ? ' · ' : ' ' }}{{ l.nombre }} ({{ l.lote }}, {{ l.estado === 'vencido' ? 'vencido' : 'vence en ' + l.dias + ' d' }})
                        </span>
                        <span v-if="alertas.length > 6"> · y {{ alertas.length - 6 }} más</span>
                    </div>

                    <div class="mb-4 flex flex-wrap justify-between gap-2">
                        <button type="button" :class="boton" @click="abrir">Registrar producción</button>
                        <ExportarMenu :hojas="hojas" archivo="produccion_y_lotes" />
                    </div>

                    <div class="mb-4 border-b border-gray-200 flex gap-6 text-sm">
                        <button v-for="[k, t] in [['lotes', 'Lotes en existencia'], ['historial', 'Historial de producción']]" :key="k" type="button"
                            @click="pestana = k" class="pb-2 -mb-px border-b-2 font-medium"
                            :class="pestana === k ? 'border-indigo-500 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700'">{{ t }}</button>
                    </div>

                    <!-- Lotes -->
                    <div v-if="pestana === 'lotes'">
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr class="bg-gray-100 text-gray-600 uppercase text-xs">
                                        <th class="py-3 px-4 text-left">Producto / materia prima</th>
                                        <th class="py-3 px-4 text-left">Lote</th>
                                        <th class="py-3 px-4 text-left">Producido / comprado</th>
                                        <th class="py-3 px-4 text-left">Vence</th>
                                        <th class="py-3 px-4 text-right">Días</th>
                                        <th class="py-3 px-4 text-right">En existencia</th>
                                        <th class="py-3 px-4 text-left">Estado</th>
                                    </tr>
                                </thead>
                                <tbody class="text-gray-700">
                                    <tr v-if="!todosLotes.length">
                                        <td colspan="7" class="py-8 text-center text-gray-500">Aún no hay lotes. Registra una producción para empezar.</td>
                                    </tr>
                                    <tr v-for="(l, i) in todosLotes" :key="i" class="border-b border-gray-200 hover:bg-gray-50">
                                        <td class="py-2 px-4">{{ l.nombre }} <span v-if="l.tipo === 'materia_prima'" class="ml-1 text-xs text-gray-400">(materia prima)</span></td>
                                        <td class="py-2 px-4 font-mono text-xs">{{ l.lote }}</td>
                                        <td class="py-2 px-4">{{ formatoFecha(l.fecha) }}</td>
                                        <td class="py-2 px-4">{{ l.vence ? formatoFecha(l.vence) : '—' }}</td>
                                        <td class="py-2 px-4 text-right tabular-nums">{{ textoDias(l) }}</td>
                                        <td class="py-2 px-4 text-right tabular-nums">{{ textoCantidad(l.restante, l.unidad) }}</td>
                                        <td class="py-2 px-4">
                                            <span class="px-2 py-1 rounded-full text-xs font-semibold" :class="ESTADOS[l.estado].clase">{{ ESTADOS[l.estado].texto }}</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="mt-3 text-xs text-gray-500">
                            Las existencias se asignan a los lotes más recientes (se vende primero lo más antiguo).
                            <span v-if="lotes.sinLote.length"> Sin lote registrado:
                                {{ lotes.sinLote.map((s) => `${s.cantidad} × ${s.producto}`).join(', ') }}.</span>
                        </p>
                    </div>

                    <!-- Historial -->
                    <div v-else>
                        <input v-model="buscar" type="text" placeholder="Buscar por producto o lote..." :class="input" class="mb-4 max-w-md" />
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr class="bg-gray-100 text-gray-600 uppercase text-xs">
                                        <th v-for="[k, t] in [['fecha', 'Fecha'], ['producto', 'Producto'], ['lote', 'Lote'], ['cantidad', 'Cantidad'], ['fecha_vencimiento', 'Vence'], ['costo_materia', 'Costo de materia']]"
                                            :key="k" @click="tabla.changeSort(k)" class="py-3 px-4 text-left cursor-pointer select-none">
                                            {{ t }} <span v-if="tabla.sortColumn.value === k">{{ tabla.sortDirection.value === 'asc' ? '▲' : '▼' }}</span>
                                        </th>
                                        <th class="py-3 px-4 text-left">Registró</th>
                                        <th class="py-3 px-4 text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody class="text-gray-700">
                                    <tr v-if="!tabla.paginadas.value.length">
                                        <td colspan="8" class="py-8 text-center text-gray-500">Sin producciones registradas.</td>
                                    </tr>
                                    <tr v-for="p in tabla.paginadas.value" :key="p.id" class="border-b border-gray-200 hover:bg-gray-50">
                                        <td class="py-2 px-4 whitespace-nowrap">{{ formatoFecha(p.fecha) }}</td>
                                        <td class="py-2 px-4">{{ p.producto?.nombre }}</td>
                                        <td class="py-2 px-4 font-mono text-xs">{{ p.lote }}</td>
                                        <td class="py-2 px-4 text-right tabular-nums">{{ p.cantidad }}</td>
                                        <td class="py-2 px-4 whitespace-nowrap">{{ p.fecha_vencimiento ? formatoFecha(p.fecha_vencimiento) : '—' }}</td>
                                        <td class="py-2 px-4 whitespace-nowrap">{{ formatoMoneda(p.costo_materia) }}
                                            <span class="text-xs text-gray-400">({{ formatoMoneda(p.costo_materia / p.cantidad) }} c/u)</span></td>
                                        <td class="py-2 px-4">{{ p.usuario?.name ?? '—' }}</td>
                                        <td class="py-2 px-4 text-center">
                                            <button type="button" title="Anular producción" @click="anular(p)" class="w-4 transform hover:text-red-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <Paginacion :pagina="tabla.currentPage.value" :total="tabla.totalPages.value" :registros="filtradas.length" @cambiar="tabla.irAPagina" />
                    </div>
                </div>
            </div>
        </div>

        <JetDialogModal :show="showModal" @close="cerrar" max-width="2xl">
            <template #title>Registrar producción</template>
            <template #content>
                <form @submit.prevent="guardar" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <JetInputLabel for="producto" value="Producto *" />
                        <select id="producto" v-model="form.producto_id" :class="input" required>
                            <option value="" disabled>Selecciona el producto elaborado</option>
                            <option v-for="p in productos" :key="p.id" :value="p.id">{{ p.nombre }} (stock: {{ p.cantidadDisponible }})</option>
                        </select>
                        <JetInputError :message="form.errors.producto_id" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="cantidad" value="Unidades producidas *" />
                        <input id="cantidad" v-model.number="form.cantidad" type="number" min="1" step="1" :class="input" required />
                        <JetInputError :message="form.errors.cantidad" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="fecha" value="Fecha de producción *" />
                        <input id="fecha" v-model="form.fecha" type="date" :max="hoyISO()" :class="input" required />
                        <JetInputError :message="form.errors.fecha" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="lote" value="Lote (opcional)" />
                        <input id="lote" v-model="form.lote" type="text" maxlength="40" :class="input" placeholder="Se genera automáticamente" />
                        <JetInputError :message="form.errors.lote" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="vence" value="Fecha de vencimiento" />
                        <input id="vence" v-model="form.fecha_vencimiento" type="date" :min="form.fecha" :class="input" />
                        <p class="mt-1 text-xs text-gray-500">
                            <template v-if="vencimientoSugerido">Vacío = {{ formatoFecha(vencimientoSugerido) }} ({{ producto.vida_util_dias }} días de vida útil).</template>
                            <template v-else>Este producto no tiene vida útil definida; ingresa la fecha si aplica.</template>
                        </p>
                        <JetInputError :message="form.errors.fecha_vencimiento" class="mt-2" />
                    </div>

                    <div v-if="producto" class="sm:col-span-2 rounded-md border border-gray-200 p-3 text-sm">
                        <p class="font-semibold mb-2">Materia prima que se descontará</p>
                        <p v-if="!necesidades.length" class="text-red-600">Este producto no tiene receta. Agrégala en Productos para poder producirlo.</p>
                        <table v-else class="w-full text-xs">
                            <thead>
                                <tr class="text-gray-500 uppercase"><th class="text-left py-1">Materia prima</th><th class="text-right">Necesaria</th><th class="text-right">Disponible</th><th class="text-right">Costo</th><th></th></tr>
                            </thead>
                            <tbody>
                                <tr v-for="n in necesidades" :key="n.id" class="border-t border-gray-100">
                                    <td class="py-1">{{ n.nombre }}</td>
                                    <td class="text-right tabular-nums">{{ formatoNumero(n.necesaria, 3) }} {{ n.unidadMedida }}</td>
                                    <td class="text-right tabular-nums">{{ formatoNumero(n.cantidadDisponible) }} {{ n.unidadMedida }}</td>
                                    <td class="text-right tabular-nums">{{ formatoMoneda(n.costo) }}</td>
                                    <td class="text-right pl-2" :class="n.alcanza ? 'text-green-600' : 'text-red-600 font-semibold'">{{ n.alcanza ? '✓' : 'Falta' }}</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="border-t font-semibold"><td colspan="3" class="py-1 text-right">Costo de materia:</td><td class="text-right tabular-nums">{{ formatoMoneda(costoTotal) }}</td>
                                    <td></td></tr>
                                <tr class="text-gray-500"><td colspan="3" class="text-right">Por unidad:</td><td class="text-right tabular-nums">{{ formatoMoneda(costoTotal / Math.max(1, aNumero(form.cantidad))) }}</td><td></td></tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="sm:col-span-2">
                        <JetInputLabel for="notas" value="Notas" />
                        <textarea id="notas" v-model="form.notas" rows="2" maxlength="1000" :class="input"></textarea>
                    </div>
                </form>
            </template>
            <template #footer>
                <JetSecondaryButton @click="cerrar">Cancelar</JetSecondaryButton>
                <button type="button" class="ml-3" :class="boton" :disabled="form.processing || (producto && !todoAlcanza)" @click="guardar">Registrar</button>
            </template>
        </JetDialogModal>
    </AppLayout>
</template>
