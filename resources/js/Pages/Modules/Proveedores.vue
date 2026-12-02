<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuloCrud from '@/Components/ModuloCrud.vue';
import { aNumero, formatoMoneda, formatoFecha } from '@/utils/formato';

const props = defineProps({ proveedores: { type: Array, default: () => [] } });

const columnas = [
    { clave: 'nombre', etiqueta: 'Proveedor' },
    { clave: 'contacto', etiqueta: 'Contacto', texto: (p) => [p.contacto, p.telefono].filter(Boolean).join(' · ') || '—' },
    { clave: 'dias_credito', etiqueta: 'Crédito', texto: (p) => (p.dias_credito > 0 ? `${p.dias_credito} días` : 'Contado') },
    { clave: 'compras_count', etiqueta: 'Compras' },
    { clave: 'total_comprado', etiqueta: 'Total comprado', texto: (p) => formatoMoneda(p.total_comprado) },
    { clave: 'saldo_por_pagar', etiqueta: 'Por pagar', texto: (p) => (aNumero(p.saldo_por_pagar) > 0 ? formatoMoneda(p.saldo_por_pagar) : '—'),
        clase: (p) => (aNumero(p.saldo_por_pagar) > 0 ? 'whitespace-nowrap text-red-700 font-semibold' : 'whitespace-nowrap') },
    { clave: 'ultima_compra', etiqueta: 'Última compra', texto: (p) => (p.ultima_compra ? formatoFecha(p.ultima_compra) : '—') },
    { clave: 'activo', etiqueta: 'Estado', badge: (p) => (p.activo ? { texto: 'Activo', clase: 'bg-green-100 text-green-800' } : { texto: 'Inactivo', clase: 'bg-gray-200 text-gray-700' }),
        orden: (p) => (p.activo ? 1 : 0) },
];

const campos = [
    { clave: 'nombre', etiqueta: 'Nombre del proveedor', requerido: true, completo: true },
    { clave: 'contacto', etiqueta: 'Persona de contacto' },
    { clave: 'telefono', etiqueta: 'Teléfono', tipo: 'tel' },
    { clave: 'email', etiqueta: 'Correo electrónico', tipo: 'email' },
    { clave: 'nit', etiqueta: 'NIT' },
    { clave: 'direccion', etiqueta: 'Dirección', completo: true },
    { clave: 'dias_credito', etiqueta: 'Días de crédito', tipo: 'number', min: 0, max: 365, paso: 1, ayuda: '0 = pago de contado.' },
    { clave: 'condiciones', etiqueta: 'Condiciones comerciales', tipo: 'textarea', placeholder: 'Pedido mínimo, descuentos, días de entrega...' },
    { clave: 'notas', etiqueta: 'Notas internas', tipo: 'textarea' },
    { clave: 'activo', etiqueta: 'Proveedor activo', tipo: 'checkbox' },
];

const hojas = () => [{
    nombre: 'Proveedores',
    titulo: 'Chocolatería · Proveedores',
    columnas: [
        { clave: 'nombre', titulo: 'Proveedor', ancho: 30 },
        { clave: 'contacto', titulo: 'Contacto', ancho: 22 },
        { clave: 'telefono', titulo: 'Teléfono', ancho: 14, alinear: 'center' },
        { clave: 'email', titulo: 'Correo', ancho: 30 },
        { clave: 'nit', titulo: 'NIT', ancho: 14, alinear: 'center' },
        { clave: 'credito', titulo: 'Días de crédito', formato: 'entero', ancho: 14 },
        { clave: 'compras', titulo: 'Compras', formato: 'entero', ancho: 11, total: true },
        { clave: 'total', titulo: 'Total comprado', formato: 'moneda', ancho: 16, total: true },
        { clave: 'saldo', titulo: 'Por pagar', formato: 'moneda', ancho: 15, total: true },
        { clave: 'estado', titulo: 'Estado', ancho: 11, alinear: 'center' },
    ],
    filas: props.proveedores.map((p) => ({
        nombre: p.nombre, contacto: p.contacto ?? '', telefono: p.telefono ?? '', email: p.email ?? '', nit: p.nit ?? '',
        credito: p.dias_credito, compras: p.compras_count, total: aNumero(p.total_comprado), saldo: aNumero(p.saldo_por_pagar),
        estado: p.activo ? 'Activo' : 'Inactivo',
    })),
}];
</script>

<template>
    <AppLayout title="Proveedores">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Proveedores</h2>
        </template>
        <ModuloCrud
            :filas="proveedores" :columnas="columnas" :campos="campos" singular="Proveedor"
            :inicial="{ nombre: '', contacto: '', telefono: '', email: '', nit: '', direccion: '', dias_credito: 0, condiciones: '', notas: '', activo: true }"
            :rutas="{ store: 'proveedores.store', update: 'proveedores.update', destroy: 'proveedores.destroy' }"
            :buscar="(p) => [p.nombre, p.contacto, p.telefono, p.email, p.nit].join(' ')"
            buscar-placeholder="Buscar por nombre, contacto, teléfono o NIT..."
            :ordenInicial="{ orden: 'nombre', direccion: 'asc' }"
            :hojas="hojas" archivo="proveedores"
            :confirmar="(p) => `¿Eliminar al proveedor «${p.nombre}»?`"
            vacio='Aún no hay proveedores. Crea el primero con "Agregar Proveedor".' />
    </AppLayout>
</template>
