<script setup>
defineProps({
    pagina: { type: Number, required: true },
    total: { type: Number, required: true },
    registros: { type: Number, default: 0 },
});
defineEmits(['cambiar']);
</script>

<template>
    <div class="flex justify-between items-center mt-4 text-sm">
        <button type="button" @click="$emit('cambiar', pagina - 1)" :disabled="pagina <= 1"
            class="px-4 py-2 bg-gray-300 rounded-md disabled:opacity-40 disabled:cursor-not-allowed">Anterior</button>
        <span>Página {{ pagina }} de {{ total }} · {{ registros }} registro(s)</span>
        <button type="button" @click="$emit('cambiar', pagina + 1)" :disabled="pagina >= total"
            class="px-4 py-2 bg-gray-300 rounded-md disabled:opacity-40 disabled:cursor-not-allowed">Siguiente</button>
    </div>
</template>
