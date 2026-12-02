<script setup>
import { computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuloCrud from '@/Components/ModuloCrud.vue';
import { useListadoServidor } from '@/utils/useListadoServidor';
import { aNumero, formatoMoneda, formatoFecha, hoyISO } from '@/utils/formato';

const props = defineProps({
    gastos: { type: Object, default: () => ({ data: [], total: 0, current_page: 1, last_page: 1 }) },
    consulta: { type: Object, default: () => ({}) },
    total: { type: Number, default: 0 },
    proveedores: { type: Array, default: () => [] },
    categorias: { type: Array, default: () => [] },
});

// Búsqueda, filtros, orden y paginación se resuelven en el servidor.
const listado = useListadoServidor({
    ruta: 'gastos.index',
    paginador: () => props.gastos,
    consulta: () => props.consulta,
    claves: ['categoria', 'desde', 'hasta'],
    only: ['gastos', 'total'],
    rutaExportar: 'gastos.exportar',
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
    { clave: 'fecha', etiqueta: 'Fecha', tipo: 'date', requerido: true, max: hoyISO() },
    { clave: 'categoria', etiqueta: 'Categoría', tipo: 'select', requerido: true, opciones: props.categorias.map((c) => ({ valor: c, etiqueta: c })) },
    { clave: 'descripcion', etiqueta: 'Descripción', requerido: true, completo: true, placeholder: 'Ej.: recibo de luz de noviembre' },
    { clave: 'monto', etiqueta: 'Monto (Q)', tipo: 'number', paso: 0.01, min: 0.01, requerido: true },
    { clave: 'proveedor_id', etiqueta: 'Proveedor (opcional)', tipo: 'select', vacio: 'Sin proveedor', opciones: props.proveedores.map((p) => ({ valor: p.id, etiqueta: p.nombre })) },
]);

const hojas = async () => {
    const todos = await listado.todasLasFilas();
    return [{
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
    filas: todos.map((g) => ({
        fecha: formatoFecha(g.fecha), categoria: g.categoria, descripcion: g.descripcion,
        proveedor: g.proveedor?.nombre ?? '', monto: aNumero(g.monto), usuario: g.usuario?.name ?? '',
    })),
    }];
};
</script>

<template>
    <AppLayout title="Gastos de operación">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Gastos de operación</h2>
        </template>
        <ModuloCrud
            :filas="gastos.data" :listado="listado" :columnas="columnas" :campos="campos" singular="Gasto"
            :inicial="{ fecha: hoyISO(), categoria: '', descripcion: '', monto: '', proveedor_id: '' }"
            :rutas="{ store: 'gastos.store', update: 'gastos.update', destroy: 'gastos.destroy' }"
            buscar-placeholder="Buscar por descripción, categoría o proveedor..."
            :filtros="[{ clave: 'categoria', etiqueta: 'Todas las categorías', opciones: categorias.map((c) => ({ valor: c, etiqueta: c })) }]"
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
            <template #pie-tabla>
                <tfoot v-if="gastos.total">
                    <tr class="text-sm text-gray-700">
                        <td colspan="4" class="py-3 px-4 text-right font-semibold">Total de lo filtrado ({{ gastos.total }} registros):</td>
                        <td class="py-3 px-4 font-bold">{{ formatoMoneda(total) }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </template>
        </ModuloCrud>
    </AppLayout>
</template>
