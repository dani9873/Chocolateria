<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import JetDialogModal from '@/Components/DialogModal.vue';
import JetSecondaryButton from '@/Components/SecondaryButton.vue';
import JetInputLabel from '@/Components/InputLabel.vue';
import JetInputError from '@/Components/InputError.vue';
import ExportarMenu from '@/Components/ExportarMenu.vue';
import { aNumero, formatoMoneda, formatoNumero, formatoFecha, hoyISO } from '@/utils/formato';

const props = defineProps({ conteos: { type: Array, default: () => [] } });

const input = 'mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm';
const boton = 'inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 disabled:opacity-25 transition';
const TIPOS = { producto: 'Productos terminados', materia_prima: 'Materias primas' };

const showNuevo = ref(false);
const abiertoId = ref(null);
const abierto = computed(() => props.conteos.find((c) => c.id === abiertoId.value) ?? null);

const nuevo = useForm({ tipo: 'producto', fecha: hoyISO(), notas: '' });
const crear = () => nuevo.transform((d) => ({ ...d, notas: d.notas || null })).post(route('conteos.store'), {
    preserveScroll: true,
    onSuccess: () => {
        showNuevo.value = false;
        nuevo.reset();
        if (props.conteos[0]) abrir(props.conteos[0]); // el más reciente
    },
});

// Cantidades contadas editables del conteo abierto.
const contadas = ref({});
const abrir = (c) => {
    abiertoId.value = c.id;
    contadas.value = Object.fromEntries(c.items.map((i) => [i.id, i.cantidad_contada ?? '']));
};

const diferencia = (i) => (contadas.value[i.id] === '' || contadas.value[i.id] === undefined ? null : aNumero(contadas.value[i.id]) - aNumero(i.cantidad_sistema));
const valorDif = (i) => (diferencia(i) === null ? 0 : diferencia(i) * aNumero(i.valor_unitario));
const resumen = (c, usarEditado = false) => {
    const items = c.items;
    const dif = (i) => (usarEditado ? diferencia(i) : (i.cantidad_contada === null ? null : aNumero(i.cantidad_contada) - aNumero(i.cantidad_sistema)));
    const contados = items.filter((i) => dif(i) !== null);
    return {
        total: items.length,
        contados: contados.length,
        conDiferencia: contados.filter((i) => dif(i) !== 0).length,
        valor: contados.reduce((s, i) => s + dif(i) * aNumero(i.valor_unitario), 0),
    };
};
const resumenAbierto = computed(() => (abierto.value ? resumen(abierto.value, abierto.value.estado === 'borrador') : null));

const guardando = ref(false);
const guardar = (despues = null) => {
    guardando.value = true;
    router.put(route('conteos.guardar', abierto.value.id), {
        items: abierto.value.items.map((i) => ({ id: i.id, cantidad_contada: contadas.value[i.id] === '' ? null : contadas.value[i.id] })),
    }, { preserveScroll: true, onFinish: () => { guardando.value = false; if (despues) despues(); } });
};
const aplicar = () => {
    const r = resumenAbierto.value;
    if (!r.contados) { alert('Ingresa al menos una cantidad contada.'); return; }
    if (confirm(`Se ajustará el inventario de ${r.conDiferencia} artículo(s) con diferencia (valor: ${formatoMoneda(r.valor)}). Esta acción no se puede deshacer. ¿Continuar?`)) {
        guardar(() => router.post(route('conteos.aplicar', abierto.value.id), {}, { preserveScroll: true }));
    }
};
const eliminar = (c) => { if (confirm('¿Eliminar este conteo en borrador?')) { router.delete(route('conteos.destroy', c.id), { preserveScroll: true }); abiertoId.value = null; } };

const dif = (i) => (abierto.value.estado === 'borrador' ? diferencia(i) : (i.cantidad_contada === null ? null : aNumero(i.cantidad_contada) - aNumero(i.cantidad_sistema)));
const claseDif = (d) => (d === null ? 'text-gray-300' : d === 0 ? 'text-green-700' : 'text-red-700 font-semibold');
const textoDif = (d) => (d === null ? '—' : d === 0 ? 'Sin diferencia' : (d > 0 ? '+' : '−') + formatoNumero(Math.abs(d)));

const hojas = () => !abierto.value ? [] : [{
    nombre: 'Conteo',
    titulo: `Chocolatería · Conteo físico de ${TIPOS[abierto.value.tipo]} (${formatoFecha(abierto.value.fecha)})`,
    subtitulo: `Estado: ${abierto.value.estado === 'aplicado' ? 'aplicado' : 'borrador'}${abierto.value.notas ? ' · ' + abierto.value.notas : ''}`,
    columnas: [
        { clave: 'nombre', titulo: 'Artículo', ancho: 36 },
        { clave: 'unidad', titulo: 'Unidad', ancho: 11, alinear: 'center' },
        { clave: 'sistema', titulo: 'Según sistema', formato: 'numero', ancho: 16 },
        { clave: 'contada', titulo: 'Contado', formato: 'numero', ancho: 14 },
        { clave: 'dif', titulo: 'Diferencia', formato: 'numero', ancho: 14 },
        { clave: 'valor', titulo: 'Valor de la diferencia', formato: 'moneda', ancho: 22, total: true },
    ],
    filas: abierto.value.items.map((i) => ({
        nombre: i.item_nombre, unidad: i.unidad ?? '', sistema: aNumero(i.cantidad_sistema),
        contada: dif(i) === null ? '' : aNumero(contadas.value[i.id] ?? i.cantidad_contada),
        dif: dif(i) === null ? '' : Math.round(dif(i) * 100) / 100, valor: Math.round(valorDif(i) * 100) / 100,
    })),
}];
</script>

<template>
    <AppLayout title="Conteo físico">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Conteo físico de inventario</h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Lista de conteos -->
                <div class="bg-white shadow-xl sm:rounded-lg p-6 lg:col-span-1">
                    <button type="button" :class="boton" class="mb-4" @click="showNuevo = true">Nuevo conteo</button>
                    <p v-if="!conteos.length" class="text-sm text-gray-500">Aún no hay conteos. Un conteo compara lo que dice el sistema contra lo que hay físicamente.</p>
                    <ul class="space-y-2">
                        <li v-for="c in conteos" :key="c.id">
                            <button type="button" @click="abrir(c)" class="w-full text-left rounded-md border p-3 hover:bg-gray-50"
                                :class="abiertoId === c.id ? 'border-indigo-400 bg-indigo-50/40' : 'border-gray-200'">
                                <div class="flex justify-between items-center">
                                    <span class="font-medium text-sm">{{ TIPOS[c.tipo] }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold" :class="c.estado === 'aplicado' ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800'">
                                        {{ c.estado === 'aplicado' ? 'Aplicado' : 'Borrador' }}</span>
                                </div>
                                <div class="text-xs text-gray-500">{{ formatoFecha(c.fecha) }} · {{ c.usuario?.name }}</div>
                                <div class="text-xs mt-1" :class="resumen(c).conDiferencia ? 'text-red-700' : 'text-gray-500'">
                                    {{ resumen(c).contados }}/{{ resumen(c).total }} contados · {{ resumen(c).conDiferencia }} con diferencia
                                    <template v-if="resumen(c).conDiferencia"> ({{ formatoMoneda(resumen(c).valor) }})</template>
                                </div>
                            </button>
                        </li>
                    </ul>
                </div>

                <!-- Detalle -->
                <div class="bg-white shadow-xl sm:rounded-lg p-6 lg:col-span-2">
                    <p v-if="!abierto" class="text-sm text-gray-500">Selecciona un conteo de la lista o crea uno nuevo.</p>
                    <template v-else>
                        <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <h3 class="text-lg font-semibold">{{ TIPOS[abierto.tipo] }} · {{ formatoFecha(abierto.fecha) }}</h3>
                                <p v-if="abierto.notas" class="text-sm text-gray-500">{{ abierto.notas }}</p>
                            </div>
                            <ExportarMenu :hojas="hojas" :archivo="`conteo_${abierto.tipo}_${abierto.fecha}`" />
                        </div>

                        <div class="mb-3 grid grid-cols-3 gap-3 text-center text-sm">
                            <div class="rounded-md border border-gray-200 p-2"><p class="text-xs text-gray-500">Contados</p><p class="font-bold">{{ resumenAbierto.contados }} / {{ resumenAbierto.total }}</p></div>
                            <div class="rounded-md border border-gray-200 p-2"><p class="text-xs text-gray-500">Con diferencia</p><p class="font-bold" :class="resumenAbierto.conDiferencia ? 'text-red-700' : ''">{{ resumenAbierto.conDiferencia }}</p></div>
                            <div class="rounded-md border border-gray-200 p-2"><p class="text-xs text-gray-500">Valor de la diferencia</p>
                                <p class="font-bold tabular-nums" :class="resumenAbierto.valor < 0 ? 'text-red-700' : resumenAbierto.valor > 0 ? 'text-green-700' : ''">{{ formatoMoneda(resumenAbierto.valor) }}</p></div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead><tr class="bg-gray-100 text-gray-600 uppercase text-xs">
                                    <th class="py-2 px-3 text-left">Artículo</th><th class="py-2 px-3 text-right">Sistema</th><th class="py-2 px-3 text-right w-32">Contado</th>
                                    <th class="py-2 px-3 text-right">Diferencia</th><th class="py-2 px-3 text-right">Valor</th></tr></thead>
                                <tbody class="text-gray-700">
                                    <tr v-for="i in abierto.items" :key="i.id" class="border-b border-gray-200">
                                        <td class="py-2 px-3">{{ i.item_nombre }} <span class="text-xs text-gray-400">({{ i.unidad }})</span></td>
                                        <td class="py-2 px-3 text-right tabular-nums">{{ formatoNumero(i.cantidad_sistema) }}</td>
                                        <td class="py-2 px-3 text-right">
                                            <input v-if="abierto.estado === 'borrador'" v-model="contadas[i.id]" type="number" min="0" step="0.01"
                                                class="w-28 text-right border-gray-300 rounded-md shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200" />
                                            <span v-else class="tabular-nums">{{ i.cantidad_contada === null ? '—' : formatoNumero(i.cantidad_contada) }}</span>
                                        </td>
                                        <td class="py-2 px-3 text-right" :class="claseDif(dif(i))">{{ textoDif(dif(i)) }}</td>
                                        <td class="py-2 px-3 text-right tabular-nums text-xs" :class="claseDif(dif(i))">{{ dif(i) ? formatoMoneda(valorDif(i)) : '' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div v-if="abierto.estado === 'borrador'" class="mt-4 flex flex-wrap justify-between gap-2">
                            <button type="button" class="text-sm text-red-600 hover:text-red-800" @click="eliminar(abierto)">Eliminar borrador</button>
                            <div class="flex gap-2">
                                <JetSecondaryButton :disabled="guardando" @click="guardar()">Guardar conteo</JetSecondaryButton>
                                <button type="button" :class="boton" :disabled="guardando" @click="aplicar">Aplicar al inventario</button>
                            </div>
                        </div>
                        <p v-else class="mt-4 text-xs text-gray-500">Conteo aplicado el {{ formatoFecha(abierto.aplicado_at) }}; se conserva como historial.</p>
                        <p v-if="abierto.estado === 'borrador'" class="mt-2 text-xs text-gray-500">
                            Al aplicar se suma la diferencia al inventario actual (las ventas hechas durante el conteo no se pierden). Las diferencias de materia prima quedan como ajuste en Compras.
                        </p>
                    </template>
                </div>
            </div>
        </div>

        <JetDialogModal :show="showNuevo" @close="showNuevo = false">
            <template #title>Nuevo conteo físico</template>
            <template #content>
                <div class="grid grid-cols-1 gap-4">
                    <div>
                        <JetInputLabel for="tipo" value="¿Qué vas a contar? *" />
                        <select id="tipo" v-model="nuevo.tipo" :class="input">
                            <option v-for="(t, k) in TIPOS" :key="k" :value="k">{{ t }}</option>
                        </select>
                        <JetInputError :message="nuevo.errors.tipo" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="fecha" value="Fecha *" />
                        <input id="fecha" v-model="nuevo.fecha" type="date" :class="input" />
                        <JetInputError :message="nuevo.errors.fecha" class="mt-2" />
                    </div>
                    <div>
                        <JetInputLabel for="notas" value="Notas" />
                        <textarea id="notas" v-model="nuevo.notas" rows="2" :class="input" placeholder="Ej.: conteo mensual de bodega"></textarea>
                    </div>
                    <p class="text-xs text-gray-500">Se toma una foto del inventario actual del sistema para compararla con lo que cuentes.</p>
                </div>
            </template>
            <template #footer>
                <JetSecondaryButton @click="showNuevo = false">Cancelar</JetSecondaryButton>
                <button type="button" class="ml-3" :class="boton" :disabled="nuevo.processing" @click="crear">Crear conteo</button>
            </template>
        </JetDialogModal>
    </AppLayout>
</template>
