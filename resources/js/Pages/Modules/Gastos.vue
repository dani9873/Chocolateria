<script setup>
import { computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuloCrud from '@/Components/ModuloCrud.vue';
import { aNumero, formatoMoneda, formatoFecha, hoyISO } from '@/utils/formato';

const props = defineProps({
    gastos: { type: Array, default: () => [] },
    proveedores: { type: Array, default: () => [] },
    categorias: { type: Array, default: () => [] },
});

const columnas = [
    { clave: 'fecha', etiqueta: 'Fecha', texto: (g) => formatoFecha(g.fecha) },
    { clave: 'categoria', etiqueta: 'Categoría' },
    { clave: 'descripcion', etiqueta: 'Descripción', clase: () => '' },
    { clave: 'proveedor', etiqueta: 'Proveedor', texto: (g) => g.proveedor?.nombre ?? '—', orden: (g) => g.proveedor?.nombre },
    { clave: 'monto', etiqueta: 'Monto', texto: (g) => formatoMoneda(g.monto) },
    { clave: 'usuario', etiqueta: 'Registró', texto: (g) => g.usuario?.name ?? '—', orden: (g) => g.usuario?.name },
];

const campos = computed(() => [
    { clave: 'fecha', etiqueta: 'Fecha', tipo: 'date', requerido: true },
    { clave: 'categoria', etiqueta: 'Categoría', tipo: 'select', requerido: true, opciones: props.categorias.map((c) => ({ valor: c, etiqueta: c })) },
    { clave: 'descripcion', etiqueta: 'Descripción', requerido: true, completo: true, placeholder: 'Ej.: recibo de luz de noviembre' },
    { clave: 'monto', etiqueta: 'Monto (Q)', tipo: 'number', paso: 0.01, min: 0.01, requerido: true },
    { clave: 'proveedor_id', etiqueta: 'Proveedor (opcional)', tipo: 'select', vacio: 'Sin proveedor', opciones: props.proveedores.map((p) => ({ valor: p.id, etiqueta: p.nombre })) },
]);

const total = (filas) => filas.reduce((s, g) => s + aNumero(g.monto), 0);

const hojas = () => [{
    nombre: 'Gastos',
    titulo: 'Chocolatería · Gastos de operación',
    columnas: [
        { clave: 'fecha', titulo: 'Fecha', ancho: 13, alinear: 'center' },
        { clave: 'categoria', titulo: 'Categoría', ancho: 30 },
        { clave: 'descripcion', titulo: 'Descripción', ancho: 44 },
        { clave: 'proveedor', titulo: 'Proveedor', ancho: 26 },
        { clave: 'monto', titulo: 'Monto', formato: 'moneda', ancho: 16, total: true },
        { clave: 'usuario', titulo: 'Registró', ancho: 20 },
    ],
    filas: props.gastos.map((g) => ({
        fecha: formatoFecha(g.fecha), categoria: g.categoria, descripcion: g.descripcion,
        proveedor: g.proveedor?.nombre ?? '', monto: aNumero(g.monto), usuario: g.usuario?.name ?? '',
    })),
}];
</script>

<template>
    <AppLayout title="Gastos de operación">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Gastos de operación</h2>
        </template>
        <ModuloCrud
            :filas="gastos" :columnas="columnas" :campos="campos" singular="Gasto"
            :inicial="{ fecha: hoyISO(), categoria: '', descripcion: '', monto: '', proveedor_id: '' }"
            :rutas="{ store: 'gastos.store', update: 'gastos.update', destroy: 'gastos.destroy' }"
            :buscar="(g) => [g.descripcion, g.categoria, g.proveedor?.nombre].join(' ')"
            buscar-placeholder="Buscar por descripción, categoría o proveedor..."
            :filtros="[{ etiqueta: 'Todas las categorías', opciones: categorias.map((c) => ({ valor: c, etiqueta: c })), prueba: (g, v) => g.categoria === v }]"
            :ordenInicial="{ orden: 'fecha', direccion: 'desc' }"
            :hojas="hojas" archivo="gastos"
            :confirmar="(g) => `¿Eliminar el gasto «${g.descripcion}» de ${formatoMoneda(g.monto)}?`"
            vacio='Aún no hay gastos. Registra alquiler, luz, sueldos... para ver la utilidad real.'>
            <template #arriba>
                <p class="mb-4 text-sm text-gray-600">
                    Los gastos de operación se restan de la utilidad en el dashboard y en los reportes.
                    Las compras de materia prima <strong>no</strong> se registran aquí: ya se cuentan en el costo de lo vendido.
                </p>
            </template>
            <template #pie-tabla="{ filas }">
                <tfoot v-if="filas.length">
                    <tr class="text-sm text-gray-700">
                        <td colspan="4" class="py-3 px-4 text-right font-semibold">Total filtrado:</td>
                        <td class="py-3 px-4 font-bold">{{ formatoMoneda(total(filas)) }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </template>
        </ModuloCrud>
    </AppLayout>
</template>
