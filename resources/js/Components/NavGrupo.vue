<script setup>
import { computed } from 'vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';

/** Grupo del menú superior: un botón que despliega varios enlaces. `items`: [{ etiqueta, ruta }]. */
const props = defineProps({
    etiqueta: { type: String, required: true },
    items: { type: Array, required: true },
});

const activo = computed(() => props.items.some((i) => route().current(i.ruta)));
</script>

<template>
    <div class="inline-flex items-center">
        <Dropdown align="left" width="48">
            <template #trigger>
                <button type="button"
                    class="inline-flex items-center px-1 pt-1 h-16 border-b-2 text-sm font-medium leading-5 focus:outline-none transition duration-150 ease-in-out"
                    :class="activo
                        ? 'border-indigo-400 text-gray-900'
                        : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'">
                    {{ etiqueta }}
                    <svg class="ms-1 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                    </svg>
                </button>
            </template>
            <template #content>
                <DropdownLink v-for="item in items" :key="item.ruta" :href="route(item.ruta)"
                    :class="route().current(item.ruta) ? 'bg-gray-100 font-semibold' : ''">
                    {{ item.etiqueta }}
                </DropdownLink>
            </template>
        </Dropdown>
    </div>
</template>
