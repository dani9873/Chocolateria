<script setup>
import { ref } from 'vue';
import { descargarLibro, descargarPdf } from '@/utils/formato';

/**
 * Botones "Excel" y "PDF" de un listado. `hojas` es una función (puede ser asíncrona) que devuelve las hojas
 * ({ nombre, titulo, columnas, filas }) con lo que se ve en pantalla (ya filtrado y ordenado).
 */
const props = defineProps({
    hojas: { type: Function, required: true },
    archivo: { type: String, required: true }, // nombre sin extensión
    disabled: { type: Boolean, default: false },
    etiqueta: { type: String, default: 'Exportar' },
});

const trabajando = ref(false);

const exportar = async (tipo) => {
    trabajando.value = true;
    try {
        const hojas = await props.hojas(); // puede ser asíncrona (con paginación en el servidor trae todas las filas)
        if (tipo === 'excel') await descargarLibro(hojas, `${props.archivo}.xlsx`);
        else await descargarPdf(hojas, `${props.archivo}.pdf`);
    } finally {
        trabajando.value = false;
    }
};

const clase = 'inline-flex items-center px-3 py-2 bg-white border border-gray-300 font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:text-gray-500 focus:outline-none focus:ring focus:ring-blue-200 active:bg-gray-50 disabled:opacity-25 transition';
</script>

<template>
    <div class="inline-flex" role="group" :aria-label="etiqueta">
        <button type="button" :class="clase" class="rounded-l-md" :disabled="disabled || trabajando" @click="exportar('excel')"
            title="Descargar como Excel">
            {{ etiqueta }} Excel
        </button>
        <button type="button" :class="clase" class="rounded-r-md border-l-0" :disabled="disabled || trabajando" @click="exportar('pdf')"
            title="Descargar como PDF">
            PDF
        </button>
    </div>
</template>
