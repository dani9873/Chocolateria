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
import { aNumero, formatoMoneda, formatoNumero, formatoFecha, hoyISO } from '@/utils/formato';

const props = defineProps({
    ordenes: { type: Array, default: () => [] },
    proveedores: { type: Array, default: () => [] },
    materiasPrimas: { type: Array, default: () => [] },
    metodosPago: { type: Array, default: () => [] },
    siguienteNumero: { type: String, default: 'OC-0001' },
});

const input = 'mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm';
const chico = 'border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm text-sm';
const boton = 'inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 disabled:opacity-25 transition';
const METODOS = { efectivo: 'Efectivo', tarjeta: 'Tarjeta', transferencia: 'Transferencia', cheque: 'Cheque' };

const buscar = ref('');
const estadoFiltro = ref('');
const showModal = ref(false);
const editando = ref(null);
const accion = ref(null); // { tipo: 'recibir' | 'pagar', orden }

// ---- Estados derivados ----
const sumarDias = (iso, dias) => {
    const [a, m, d] = String(iso).slice(0, 10).split('-').map(Number);
    const f = new Date(a, m - 1, d + dias);
    return `${f.getFullYear()}-${String(f.getMonth() + 1).padStart(2, '0')}-${String(f.getDate()).padStart(2, '0')}`;
};
const estadoDe = (o) => {
    if (o.estado === 'cancelada') return { texto: 'Cancelada', clase: 'bg-gray-200 text-gray-700' };
    if (o.estado === 'recibida') return { texto: 'Recibida', clase: 'bg-green-100 text-green-800' };
    if (o.fecha_esperada && o.fecha_esperada < hoyISO()) return { texto: 'Pedida · atrasada', clase: 'bg-red-100 text-red-800' };
    return { texto: 'Pedida', clase: 'bg-blue-100 text-blue-800' };
};
const venceDePago = (o) => (o.estado === 'recibida' && !o.pagada_at ? sumarDias(o.fecha_recepcion, o.proveedor?.dias_credito ?? 0) : null);
const pagoDe = (o) => {
    if (o.estado === 'cancelada') return null;
    if (o.pagada_at) return { texto: 'Pagada', clase: 'bg-green-100 text-green-800' };
    if (o.estado !== 'recibida') return null;
    return venceDePago(o) < hoyISO() ? { texto: 'Por pagar · vencida', clase: 'bg-red-100 text-red-800' } : { texto: 'Por pagar', clase: 'bg-amber-100 text-amber-800' };
};
const resumenItems = (o) => o.items.map((i) => `${formatoNumero(i.cantidad)} ${i.materia_prima?.unidadMedida ?? ''} ${i.materia_prima?.nombre ?? ''}`).join(', ');

const resumen = computed(() => {
    const porPagar = props.ordenes.filter((o) => o.estado === 'recibida' && !o.pagada_at);
    return {
        porRecibir: props.ordenes.filter((o) => o.estado === 'pedida').length,
        porPagar: porPagar.reduce((s, o) => s + aNumero(o.total), 0),
        vencido: porPagar.filter((o) => venceDePago(o) < hoyISO()).reduce((s, o) => s + aNumero(o.total), 0),
    };
});

const filtradas = computed(() => {
    const t = buscar.value.trim().toLowerCase();
    return props.ordenes.filter((o) =>
        (!t || `${o.numero} ${o.proveedor?.nombre} ${resumenItems(o)}`.toLowerCase().includes(t)) &&
        (!estadoFiltro.value || estadoFiltro.value === estadoDe(o).texto.split(' ')[0] || estadoFiltro.value === pagoDe(o)?.texto.split(' · ')[0])
    );
});
const tabla = useTabla(filtradas, { orden: 'fecha', direccion: 'desc', columnas: { proveedor: (o) => o.proveedor?.nombre } });
watch([buscar, estadoFiltro], tabla.reiniciarPagina);

// ---- Formulario ----
const lineaVacia = () => ({ materia_prima_id: '', cantidad: 1, costo_unitario: 0, fecha_vencimiento: '' });
const form = useForm({ proveedor_id: '', fecha: hoyISO(), fecha_esperada: '', notas: '', items: [lineaVacia()] });
const mp = (id) => props.materiasPrimas.find((m) => m.id === id);
const totalForm = computed(() => form.items.reduce((s, i) => s + aNumero(i.cantidad) * aNumero(i.costo_unitario), 0));
const erroresItems = computed(() => Object.entries(form.errors).filter(([k]) => k === 'items' || k.startsWith('items.')).map(([, m]) => m));

const abrir = (orden = null) => {
    editando.value = orden;
    form.clearErrors();
    if (orden) {
        form.proveedor_id = orden.proveedor_id;
        form.fecha = orden.fecha;
        form.fecha_esperada = orden.fecha_esperada ?? '';
        form.notas = orden.notas ?? '';
        form.items = orden.items.map((i) => ({ materia_prima_id: i.materia_prima_id, cantidad: aNumero(i.cantidad), costo_unitario: aNumero(i.costo_unitario), fecha_vencimiento: i.fecha_vencimiento ?? '' }));
    } else {
        form.reset();
        form.fecha = hoyISO();
        form.items = [lineaVacia()];
    }
    showModal.value = true;
};
const cerrar = () => { showModal.value = false; editando.value = null; form.reset(); form.clearErrors(); };
const elegirMateria = (linea) => { linea.costo_unitario = aNumero(mp(linea.materia_prima_id)?.costoUnitario); };
const guardar = () => {
    form.transform((d) => ({ ...d, fecha_esperada: d.fecha_esperada || null, notas: d.notas || null,
        items: d.items.map((i) => ({ ...i, fecha_vencimiento: i.fecha_vencimiento || null })) }));
    const opciones = { preserveScroll: true, onSuccess: cerrar };
    if (editando.value) form.put(route('ordenes-compra.update', editando.value.id), opciones);
    else form.post(route('ordenes-compra.store'), opciones);
};

// ---- Acciones ----
const accionForm = useForm({ fecha_recepcion: hoyISO(), pagada_at: hoyISO(), metodo_pago: 'transferencia' });
const abrirAccion = (tipo, orden) => { accionForm.clearErrors(); accionForm.fecha_recepcion = hoyISO(); accionForm.pagada_at = hoyISO(); accion.value = { tipo, orden }; };
const ejecutar = () => {
    const { tipo, orden } = accion.value;
    const ruta = tipo === 'recibir' ? 'ordenes-compra.recibir' : 'ordenes-compra.pagar';
    accionForm.transform((d) => (tipo === 'recibir' ? { fecha_recepcion: d.fecha_recepcion } : { pagada_at: d.pagada_at, metodo_pago: d.metodo_pago }))
        .post(route(ruta, orden.id), { preserveScroll: true, onSuccess: () => { accion.value = null; } });
};
const cancelar = (o) => { if (confirm(`¿Cancelar la orden ${o.numero}?`)) router.post(route('ordenes-compra.cancelar', o.id), {}, { preserveScroll: true }); };
const eliminar = (o) => { if (confirm(`¿Eliminar la orden ${o.numero}?`)) router.delete(route('ordenes-compra.destroy', o.id), { preserveScroll: true }); };

const hojas = () => [{
    nombre: 'Órdenes de compra',
    titulo: 'Chocolatería · Órdenes de compra',
    columnas: [
        { clave: 'numero', titulo: 'Orden', ancho: 12, alinear: 'center' },
        { clave: 'fecha', titulo: 'Fecha', ancho: 13, alinear: 'center' },
        { clave: 'proveedor', titulo: 'Proveedor', ancho: 28 },
        { clave: 'items', titulo: 'Materias primas', ancho: 50 },
        { clave: 'total', titulo: 'Total', formato: 'moneda', ancho: 16, total: true },
        { clave: 'recepcion', titulo: 'Recibida', ancho: 13, alinear: 'center' },
        { clave: 'estado', titulo: 'Estado', ancho: 20, alinear: 'center' },
        { clave: 'pago', titulo: 'Pago', ancho: 20, alinear: 'center' },
    ],
    filas: tabla.ordenadas.value.map((o) => ({
        numero: o.numero, fecha: formatoFecha(o.fecha), proveedor: o.proveedor?.nombre ?? '', items: resumenItems(o), total: aNumero(o.total),
        recepcion: o.fecha_recepcion ? formatoFecha(o.fecha_recepcion) : '', estado: estadoDe(o).texto, pago: pagoDe(o)?.texto ?? '—',
    })),
}];
</script>

<template>
    <AppLayout title="Órdenes de compra">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Órdenes de compra</h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                    <div class="mb-4 grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="rounded-lg border border-gray-200 p-3"><p class="text-xs text-gray-500 uppercase">Por recibir</p>
                            <p class="text-xl font-bold">{{ resumen.porRecibir }}</p><p class="text-xs text-gray-500">Órdenes pedidas, en camino</p></div>
                        <div class="rounded-lg border border-gray-200 p-3"><p class="text-xs text-gray-500 uppercase">Por pagar a proveedores</p>
                            <p class="text-xl font-bold tabular-nums">{{ formatoMoneda(resumen.porPagar) }}</p><p class="text-xs text-gray-500">Recibidas y aún sin pagar</p></div>
                        <div class="rounded-lg border p-3" :class="resumen.vencido > 0 ? 'border-red-300 bg-red-50' : 'border-gray-200'"><p class="text-xs text-gray-500 uppercase">Pago vencido</p>
                            <p class="text-xl font-bold tabular-nums" :class="resumen.vencido > 0 ? 'text-red-700' : ''">{{ formatoMoneda(resumen.vencido) }}</p><p class="text-xs text-gray-500">Fuera del plazo del proveedor</p></div>
                    </div>

                    <div class="mb-4 flex flex-wrap justify-between gap-2">
                        <button type="button" :class="boton" @click="abrir()">Nueva orden de compra</button>
                        <ExportarMenu :hojas="hojas" archivo="ordenes_de_compra" :disabled="!filtradas.length" />
                    </div>

                    <div class="mb-4 grid grid-cols-1 md:grid-cols-4 gap-3">
                        <input v-model="buscar" type="text" placeholder="Buscar por orden, proveedor o materia prima..." :class="input" class="!mt-0 md:col-span-2" />
                        <select v-model="estadoFiltro" :class="input" class="!mt-0">
                            <option value="">Todos los estados</option>
                            <option v-for="e in ['Pedida', 'Recibida', 'Cancelada', 'Pagada', 'Por pagar']" :key="e" :value="e">{{ e }}</option>
                        </select>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="bg-gray-100 text-gray-600 uppercase text-xs">
                                    <th v-for="[k, t] in [['numero', 'Orden'], ['fecha', 'Fecha'], ['proveedor', 'Proveedor'], ['total', 'Total']]" :key="k" @click="tabla.changeSort(k)"
                                        class="py-3 px-4 text-left cursor-pointer select-none">{{ t }} <span v-if="tabla.sortColumn.value === k">{{ tabla.sortDirection.value === 'asc' ? '▲' : '▼' }}</span></th>
                                    <th class="py-3 px-4 text-left">Materias primas</th>
                                    <th class="py-3 px-4 text-left">Estado</th>
                                    <th class="py-3 px-4 text-left">Pago</th>
                                    <th class="py-3 px-4 text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="text-gray-700">
                                <tr v-if="!tabla.paginadas.value.length"><td colspan="8" class="py-8 text-center text-gray-500">
                                    {{ ordenes.length ? 'Ninguna orden coincide con los filtros.' : 'Aún no hay órdenes. Crea la primera con «Nueva orden de compra».' }}</td></tr>
                                <tr v-for="o in tabla.paginadas.value" :key="o.id" class="border-b border-gray-200 hover:bg-gray-50">
                                    <td class="py-2 px-4 font-mono text-xs whitespace-nowrap">{{ o.numero }}</td>
                                    <td class="py-2 px-4 whitespace-nowrap">{{ formatoFecha(o.fecha) }}</td>
                                    <td class="py-2 px-4">{{ o.proveedor?.nombre }}</td>
                                    <td class="py-2 px-4 whitespace-nowrap tabular-nums">{{ formatoMoneda(o.total) }}</td>
                                    <td class="py-2 px-4 max-w-xs truncate" :title="resumenItems(o)">{{ resumenItems(o) }}</td>
                                    <td class="py-2 px-4 whitespace-nowrap">
                                        <span class="px-2 py-1 rounded-full text-xs font-semibold" :class="estadoDe(o).clase">{{ estadoDe(o).texto }}</span>
                                        <div v-if="o.fecha_recepcion" class="text-xs text-gray-400">recibida {{ formatoFecha(o.fecha_recepcion) }}</div>
                                        <div v-else-if="o.fecha_esperada && o.estado === 'pedida'" class="text-xs text-gray-400">esperada {{ formatoFecha(o.fecha_esperada) }}</div>
                                    </td>
                                    <td class="py-2 px-4 whitespace-nowrap">
                                        <span v-if="pagoDe(o)" class="px-2 py-1 rounded-full text-xs font-semibold" :class="pagoDe(o).clase">{{ pagoDe(o).texto }}</span>
                                        <span v-else class="text-gray-400">—</span>
                                        <div v-if="venceDePago(o)" class="text-xs text-gray-400">vence {{ formatoFecha(venceDePago(o)) }}</div>
                                        <div v-else-if="o.pagada_at" class="text-xs text-gray-400">{{ formatoFecha(o.pagada_at) }} · {{ METODOS[o.metodo_pago] }}</div>
                                    </td>
                                    <td class="py-2 px-4 text-center whitespace-nowrap">
                                        <button v-if="o.estado === 'pedida'" type="button" class="text-xs px-2 py-1 rounded border border-green-600 text-green-700 hover:bg-green-50 mr-1" @click="abrirAccion('recibir', o)">Recibir</button>
                                        <button v-if="o.estado !== 'cancelada' && !o.pagada_at" type="button" class="text-xs px-2 py-1 rounded border border-indigo-600 text-indigo-700 hover:bg-indigo-50 mr-1" @click="abrirAccion('pagar', o)">Pagar</button>
                                        <button v-if="o.estado === 'pedida'" type="button" class="text-xs px-2 py-1 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 mr-1" @click="abrir(o)">Editar</button>
                                        <button v-if="o.estado === 'pedida'" type="button" class="text-xs px-2 py-1 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 mr-1" @click="cancelar(o)">Cancelar</button>
                                        <button v-if="o.estado !== 'recibida'" type="button" class="text-xs px-2 py-1 rounded border border-red-300 text-red-700 hover:bg-red-50" @click="eliminar(o)">Eliminar</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <Paginacion :pagina="tabla.currentPage.value" :total="tabla.totalPages.value" :registros="filtradas.length" @cambiar="tabla.irAPagina" />
                </div>
            </div>
        </div>

        <!-- Formulario -->
        <JetDialogModal :show="showModal" @close="cerrar" max-width="3xl">
            <template #title>{{ editando ? `Editar ${editando.numero}` : `Nueva orden de compra (${siguienteNumero})` }}</template>
            <template #content>
                <form @submit.prevent="guardar">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
                        <div>
                            <JetInputLabel for="proveedor" value="Proveedor *" />
                            <select id="proveedor" v-model="form.proveedor_id" :class="input" required>
                                <option value="" disabled>Selecciona un proveedor</option>
                                <option v-for="p in proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option>
                            </select>
                            <JetInputError :message="form.errors.proveedor_id" class="mt-2" />
                        </div>
                        <div>
                            <JetInputLabel for="fecha" value="Fecha *" />
                            <input id="fecha" v-model="form.fecha" type="date" :class="input" required />
                            <JetInputError :message="form.errors.fecha" class="mt-2" />
                        </div>
                        <div>
                            <JetInputLabel for="esperada" value="Entrega esperada" />
                            <input id="esperada" v-model="form.fecha_esperada" type="date" :min="form.fecha" :class="input" />
                            <JetInputError :message="form.errors.fecha_esperada" class="mt-2" />
                        </div>
                    </div>

                    <div class="hidden sm:grid grid-cols-12 gap-2 text-xs text-gray-500 uppercase">
                        <span class="col-span-4">Materia prima</span><span class="col-span-2">Cantidad</span><span class="col-span-2">Costo unit. (Q)</span><span class="col-span-2">Vence</span><span class="col-span-2 text-right">Subtotal</span>
                    </div>
                    <div v-for="(linea, i) in form.items" :key="i" class="grid grid-cols-12 gap-2 items-center mt-2">
                        <select v-model="linea.materia_prima_id" @change="elegirMateria(linea)" :class="chico" class="col-span-12 sm:col-span-4" required>
                            <option value="" disabled>Selecciona</option>
                            <option v-for="m in materiasPrimas" :key="m.id" :value="m.id">{{ m.nombre }} ({{ m.unidadMedida }})</option>
                        </select>
                        <input v-model.number="linea.cantidad" type="number" min="0.01" step="0.01" :class="chico" class="col-span-4 sm:col-span-2" required />
                        <input v-model.number="linea.costo_unitario" type="number" min="0" step="0.01" :class="chico" class="col-span-4 sm:col-span-2" required />
                        <input v-model="linea.fecha_vencimiento" type="date" :class="chico" class="col-span-4 sm:col-span-2" title="Vencimiento del lote (opcional)" />
                        <span class="col-span-10 sm:col-span-1 text-right text-sm font-semibold tabular-nums">{{ formatoMoneda(aNumero(linea.cantidad) * aNumero(linea.costo_unitario)) }}</span>
                        <button type="button" class="col-span-2 sm:col-span-1 text-red-600 disabled:opacity-30" :disabled="form.items.length === 1" @click="form.items.splice(i, 1)">✕</button>
                    </div>
                    <button type="button" class="mt-2 text-sm text-indigo-600 hover:text-indigo-900" @click="form.items.push(lineaVacia())">+ Agregar materia prima</button>
                    <JetInputError v-for="(m, i) in erroresItems" :key="i" :message="m" class="mt-2" />

                    <div class="mt-4">
                        <JetInputLabel for="notas" value="Notas" />
                        <textarea id="notas" v-model="form.notas" rows="2" maxlength="1000" :class="input"></textarea>
                    </div>
                    <div class="mt-3 text-right text-lg font-bold">Total: {{ formatoMoneda(totalForm) }}</div>
                </form>
            </template>
            <template #footer>
                <JetSecondaryButton @click="cerrar">Cancelar</JetSecondaryButton>
                <button type="button" class="ml-3" :class="boton" :disabled="form.processing" @click="guardar">{{ editando ? 'Actualizar' : 'Guardar' }}</button>
            </template>
        </JetDialogModal>

        <!-- Recibir / pagar -->
        <JetDialogModal :show="!!accion" @close="accion = null">
            <template #title>{{ accion?.tipo === 'recibir' ? 'Recibir' : 'Pagar' }} orden {{ accion?.orden.numero }}</template>
            <template #content>
                <div v-if="accion" class="space-y-4 text-sm">
                    <p v-if="accion.tipo === 'recibir'" class="text-gray-600">
                        Se sumará al inventario: {{ resumenItems(accion.orden) }}. Cada materia prima actualiza su último costo y se crea la compra correspondiente.
                    </p>
                    <p v-else class="text-gray-600">Total a pagar: <strong>{{ formatoMoneda(accion.orden.total) }}</strong> a {{ accion.orden.proveedor?.nombre }}.</p>
                    <div v-if="accion.tipo === 'recibir'">
                        <JetInputLabel for="frec" value="Fecha de recepción *" />
                        <input id="frec" v-model="accionForm.fecha_recepcion" type="date" :class="input" />
                        <JetInputError :message="accionForm.errors.fecha_recepcion" class="mt-2" />
                    </div>
                    <div v-else class="grid grid-cols-2 gap-4">
                        <div>
                            <JetInputLabel for="fpago" value="Fecha de pago *" />
                            <input id="fpago" v-model="accionForm.pagada_at" type="date" :class="input" />
                            <JetInputError :message="accionForm.errors.pagada_at" class="mt-2" />
                        </div>
                        <div>
                            <JetInputLabel for="mpago" value="Método *" />
                            <select id="mpago" v-model="accionForm.metodo_pago" :class="input">
                                <option v-for="m in metodosPago" :key="m" :value="m">{{ METODOS[m] }}</option>
                            </select>
                            <JetInputError :message="accionForm.errors.metodo_pago" class="mt-2" />
                        </div>
                    </div>
                </div>
            </template>
            <template #footer>
                <JetSecondaryButton @click="accion = null">Cancelar</JetSecondaryButton>
                <button type="button" class="ml-3" :class="boton" :disabled="accionForm.processing" @click="ejecutar">{{ accion?.tipo === 'recibir' ? 'Confirmar recepción' : 'Registrar pago' }}</button>
            </template>
        </JetDialogModal>
    </AppLayout>
</template>
