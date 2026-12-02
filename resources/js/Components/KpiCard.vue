<script setup>
import { computed } from 'vue';

/**
 * Tarjeta de un KPI. Si `valor` es null/undefined muestra "Sin datos" y el motivo (`vacio`),
 * en lugar de un 0 o un porcentaje engañoso.
 */
const props = defineProps({
    titulo: { type: String, required: true },
    valor: { type: [Number, String, null], default: null },
    formato: { type: Function, default: (v) => v },
    detalle: { type: String, default: '' },
    vacio: { type: String, default: 'Sin datos en el período' },
    tendencia: { type: [Number, null], default: null }, // % de cambio, con signo
    alerta: { type: Boolean, default: false },
    cargando: { type: Boolean, default: false },
});

const sinDato = computed(() => props.valor === null || props.valor === undefined);
</script>

<template>
    <div class="rounded-lg border p-4 bg-white flex flex-col gap-1"
        :class="alerta ? 'border-red-300 bg-red-50' : 'border-gray-200'">
        <h4 class="text-sm font-medium text-gray-600">{{ titulo }}</h4>
        <div v-if="cargando" class="h-8 w-24 rounded bg-gray-200 animate-pulse"></div>
        <template v-else>
            <p v-if="sinDato" class="text-lg font-semibold text-gray-400">Sin datos</p>
            <p v-else class="text-2xl font-bold text-gray-900 tabular-nums">
                {{ formato(valor) }}
                <span v-if="tendencia !== null" class="ml-1 text-sm font-semibold align-middle"
                    :class="tendencia > 0 ? 'text-green-700' : tendencia < 0 ? 'text-red-700' : 'text-gray-500'">
                    {{ tendencia > 0 ? '▲' : tendencia < 0 ? '▼' : '■' }} {{ Math.abs(tendencia).toFixed(1) }}%
                </span>
            </p>
            <p class="text-xs text-gray-500">{{ sinDato ? vacio : detalle }}</p>
        </template>
    </div>
</template>
