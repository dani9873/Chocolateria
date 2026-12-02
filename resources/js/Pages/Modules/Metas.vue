<script setup>
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ExportarMenu from '@/Components/ExportarMenu.vue';
import { aNumero, formatoMoneda } from '@/utils/formato';

const props = defineProps({
    anio: { type: Number, required: true },
    meses: { type: Array, default: () => [] },
    anios: { type: Array, default: () => [] },
});

const input = 'border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm text-sm';

const form = useForm({ anio: props.anio, metas: [] });
const cargar = () => {
    form.anio = props.anio;
    form.metas = props.meses.map((m) => ({ mes: m.mes, monto: m.meta ?? '' }));
};
cargar();
watch(() => [props.anio, props.meses], cargar);

const cambiarAnio = (e) => router.get(route('metas.index'), { anio: e.target.value }, { preserveScroll: true });

const hoy = new Date();
const mesActual = computed(() => (props.anio === hoy.getFullYear() ? hoy.getMonth() + 1 : props.anio < hoy.getFullYear() ? 13 : 0));

const filas = computed(() => props.meses.map((m, i) => {
    const meta = aNumero(form.metas[i]?.monto);
    return {
        ...m, meta, pct: meta > 0 ? (m.real / meta) * 100 : null, diferencia: meta > 0 ? m.real - meta : null,
        futuro: m.mes > mesActual.value,
    };
}));

const totales = computed(() => {
    const meta = filas.value.reduce((s, f) => s + f.meta, 0);
    const real = filas.value.reduce((s, f) => s + aNumero(f.real), 0);
    return { meta, real, pct: meta > 0 ? (real / meta) * 100 : null };
});

const color = (pct) => (pct === null ? 'bg-gray-200' : pct >= 100 ? 'bg-green-500' : pct >= 70 ? 'bg-amber-400' : 'bg-red-400');

const aplicarATodos = ref('');
const rellenar = () => {
    const v = aNumero(aplicarATodos.value);
    if (v > 0) form.metas.forEach((m) => { m.monto = v; });
};

const guardar = () => form.post(route('metas.guardar'), { preserveScroll: true });

const hojas = () => [{
    nombre: `Metas ${props.anio}`,
    titulo: `Chocolatería · Metas de ventas ${props.anio}`,
    columnas: [
        { clave: 'mes', titulo: 'Mes', ancho: 16 },
        { clave: 'meta', titulo: 'Meta', formato: 'moneda', ancho: 16, total: true },
        { clave: 'real', titulo: 'Ventas reales', formato: 'moneda', ancho: 16, total: true },
        { clave: 'pct', titulo: 'Cumplimiento', formato: 'porcentaje', ancho: 15 },
        { clave: 'dif', titulo: 'Diferencia', formato: 'moneda', ancho: 16 },
    ],
    filas: filas.value.map((f) => ({
        mes: f.nombre, meta: f.meta, real: aNumero(f.real),
        pct: f.pct === null ? '' : Math.round(f.pct * 100) / 100, dif: f.diferencia === null ? '' : Math.round(f.diferencia * 100) / 100,
    })),
}];
</script>

<template>
    <AppLayout title="Metas mensuales">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Metas mensuales de ventas</h2>
        </template>

        <div class="py-12">
            <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
                <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                    <div class="mb-4 flex flex-wrap items-end gap-3 justify-between">
                        <label class="text-sm text-gray-600">Año
                            <select :value="anio" @change="cambiarAnio" :class="input" class="block mt-1">
                                <option v-for="a in anios" :key="a" :value="a">{{ a }}</option>
                            </select>
                        </label>
                        <div class="flex items-end gap-2">
                            <label class="text-sm text-gray-600">Misma meta para todos los meses
                                <input v-model="aplicarATodos" type="number" min="0" step="100" placeholder="Q" :class="input" class="block mt-1 w-36" />
                            </label>
                            <button type="button" @click="rellenar" class="px-3 py-2 border border-gray-300 rounded-md text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">Aplicar</button>
                        </div>
                        <ExportarMenu :hojas="hojas" :archivo="`metas_${anio}`" />
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="bg-gray-100 text-gray-600 uppercase text-xs">
                                    <th class="py-3 px-4 text-left">Mes</th>
                                    <th class="py-3 px-4 text-left">Meta (Q)</th>
                                    <th class="py-3 px-4 text-right">Ventas reales</th>
                                    <th class="py-3 px-4 text-left w-56">Avance</th>
                                    <th class="py-3 px-4 text-right">Diferencia</th>
                                </tr>
                            </thead>
                            <tbody class="text-gray-700">
                                <tr v-for="(f, i) in filas" :key="f.mes" class="border-b border-gray-200" :class="{ 'bg-indigo-50/40': f.mes === mesActual }">
                                    <td class="py-2 px-4 font-medium">{{ f.nombre }}<span v-if="f.mes === mesActual" class="ml-2 text-xs text-indigo-600">(mes actual)</span></td>
                                    <td class="py-2 px-4">
                                        <input v-model="form.metas[i].monto" type="number" min="0" step="100" :class="input" class="w-36" placeholder="Sin meta" />
                                    </td>
                                    <td class="py-2 px-4 text-right tabular-nums">{{ f.futuro && !f.real ? '—' : formatoMoneda(f.real) }}</td>
                                    <td class="py-2 px-4">
                                        <div v-if="f.pct !== null" class="flex items-center gap-2">
                                            <div class="h-2 flex-1 rounded bg-gray-200 overflow-hidden">
                                                <div class="h-2 rounded" :class="color(f.pct)" :style="{ width: Math.min(100, f.pct) + '%' }"></div>
                                            </div>
                                            <span class="w-14 text-right tabular-nums text-xs">{{ f.pct.toFixed(1) }}%</span>
                                        </div>
                                        <span v-else class="text-xs text-gray-400">Sin meta</span>
                                    </td>
                                    <td class="py-2 px-4 text-right tabular-nums" :class="f.diferencia === null || f.futuro ? 'text-gray-400' : f.diferencia >= 0 ? 'text-green-700' : 'text-red-700'">
                                        {{ f.diferencia === null || (f.futuro && !f.real) ? '—' : (f.diferencia >= 0 ? '+' : '−') + formatoMoneda(Math.abs(f.diferencia)) }}
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="font-bold text-gray-800 bg-gray-50">
                                    <td class="py-3 px-4">Total {{ anio }}</td>
                                    <td class="py-3 px-4 tabular-nums">{{ formatoMoneda(totales.meta) }}</td>
                                    <td class="py-3 px-4 text-right tabular-nums">{{ formatoMoneda(totales.real) }}</td>
                                    <td class="py-3 px-4 tabular-nums">{{ totales.pct === null ? '—' : totales.pct.toFixed(1) + '%' }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div class="mt-4 flex items-center justify-between">
                        <p class="text-xs text-gray-500">Un mes sin monto queda sin meta. El avance del mes actual también aparece en el dashboard.</p>
                        <button type="button" :disabled="form.processing" @click="guardar"
                            class="inline-flex items-center px-4 py-2 bg-gray-800 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 disabled:opacity-25 transition">
                            Guardar metas
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
