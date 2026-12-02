<script setup>
import { ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const mensajes = ref([]);
let siguienteId = 1;

const cerrar = (id) => {
    mensajes.value = mensajes.value.filter((m) => m.id !== id);
};

const agregar = (tipo, texto) => {
    if (!texto) return;
    const id = siguienteId++;
    mensajes.value.push({ id, tipo, texto });
    // Los errores se quedan hasta que el usuario los cierra.
    if (tipo === 'success') setTimeout(() => cerrar(id), 4000);
};

watch(
    () => page.props.flash,
    (flash) => {
        agregar('success', flash?.success);
        agregar('error', flash?.error);
    },
    { immediate: true }
);
</script>

<template>
    <div class="fixed top-4 right-4 z-[60] flex flex-col gap-2 w-full max-w-sm" aria-live="polite">
        <div v-for="m in mensajes" :key="m.id" role="status"
            class="flex items-start gap-3 rounded-md px-4 py-3 shadow-lg text-sm"
            :class="m.tipo === 'success' ? 'bg-green-600 text-white' : 'bg-red-600 text-white'">
            <span class="flex-1">{{ m.texto }}</span>
            <button type="button" class="font-bold opacity-80 hover:opacity-100" aria-label="Cerrar" @click="cerrar(m.id)">×</button>
        </div>
    </div>
</template>
