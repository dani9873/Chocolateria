<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, router, Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import JetDialogModal from '@/Components/DialogModal.vue';
import JetSecondaryButton from '@/Components/SecondaryButton.vue';
import JetInputLabel from '@/Components/InputLabel.vue';
import JetInputError from '@/Components/InputError.vue';
import Paginacion from '@/Components/Paginacion.vue';
import ExportarMenu from '@/Components/ExportarMenu.vue';
import { Line } from 'vue-chartjs';
import { Chart as ChartJS, Title, Tooltip, Legend, LineElement, LinearScale, PointElement, CategoryScale, Filler } from 'chart.js';
import { useListadoServidor } from '@/utils/useListadoServidor';
import { descargarDocumentoPdf } from '@/utils/documentoPdf';
import { aNumero, formatoMoneda, formatoFecha, formatoFechaHora, fechaEnRango, hoyISO } from '@/utils/formato';

ChartJS.register(Title, Tooltip, Legend, LineElement, LinearScale, PointElement, CategoryScale, Filler);

const props = defineProps({
    ventas: { type: Object, default: () => ({ data: [], total: 0, current_page: 1, last_page: 1 }) },
    consulta: { type: Object, default: () => ({}) },
    resumen: { type: Object, default: () => ({}) },
    clientes: { type: Array, default: () => [] },
    productos: { type: Array, default: () => [] },
    estados: { type: Array, default: () => [] },
    estadosAnulados: { type: Array, default: () => ['Cancelada', 'Reembolsada'] },
    cupones: { type: Array, default: () => [] },
    metodosPago: { type: Array, default: () => ['efectivo', 'tarjeta', 'transferencia', 'cheque'] },
    ventasPorMes: { type: Array, default: () => [] },
});

const input = 'mt-1 block w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm';
const inputChico = 'border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm text-sm';
const boton = 'inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring focus:ring-gray-300 disabled:opacity-25 transition';

const TIPOS = { venta: 'Venta', encargo: 'Por encargo', cotizacion: 'Cotización' };
const ENTREGAS = { tienda: 'En tienda', domicilio: 'A domicilio', recoger: 'Recoger en tienda' };
const METODOS = { efectivo: 'Efectivo', tarjeta: 'Tarjeta', transferencia: 'Transferencia', cheque: 'Cheque' };

const redondear = (n) => Math.round((aNumero(n) + Number.EPSILON) * 100) / 100;

const showModal = ref(false);
const editingVenta = ref(null);
const detalleId = ref(null);

// Búsqueda, filtros, orden y paginación se resuelven en el servidor.
const listado = useListadoServidor({
    ruta: 'ventas.index',
    paginador: () => props.ventas,
    consulta: () => props.consulta,
    claves: ['cliente_id', 'estado_id', 'tipo', 'pago', 'desde', 'hasta'],
    only: ['ventas', 'resumen'],
    rutaExportar: 'ventas.exportar',
});
const f = listado.f;
const tabla = listado.tabla;

const columnas = [
    { clave: 'fecha', etiqueta: 'Fecha' },
    { clave: 'tipo', etiqueta: 'Tipo' },
    { clave: 'cliente', etiqueta: 'Cliente' },
    { clave: 'productos', etiqueta: 'Productos' },
    { clave: 'total', etiqueta: 'Total' },
    { clave: 'pago', etiqueta: 'Pago' },
    { clave: 'estado', etiqueta: 'Estado' },
];

const estadoDe = (venta) => venta.estados?.[0] ?? null;
const esAnulada = (venta) => props.estadosAnulados.includes(estadoDe(venta)?.nombre);
const esCotizacion = (venta) => venta.tipo === 'cotizacion';

const colorEstado = (nombre) => ({
    Pendiente: 'bg-yellow-100 text-yellow-800',
    Procesando: 'bg-blue-100 text-blue-800',
    Completada: 'bg-green-100 text-green-800',
    Cancelada: 'bg-red-100 text-red-800',
    Reembolsada: 'bg-gray-200 text-gray-700',
}[nombre] ?? 'bg-gray-100 text-gray-700');

const colorTipo = (tipo) => ({
    venta: 'bg-gray-100 text-gray-700',
    encargo: 'bg-purple-100 text-purple-800',
    cotizacion: 'bg-sky-100 text-sky-800',
}[tipo]);

/** Pagada / Parcial / Sin pagar / Vencida; null si no aplica (cotización o venta anulada). */
const estadoPago = (venta) => {
    if (esCotizacion(venta) || esAnulada(venta)) return null;
    if (aNumero(venta.saldo) <= 0.004) return 'Pagada';
    if (venta.fecha_vencimiento && venta.fecha_vencimiento < hoyISO()) return 'Vencida';
    return aNumero(venta.pagado) > 0 ? 'Parcial' : 'Sin pagar';
};

const colorPago = (p) => ({
    Pagada: 'bg-green-100 text-green-800',
    Parcial: 'bg-amber-100 text-amber-800',
    'Sin pagar': 'bg-yellow-100 text-yellow-800',
    Vencida: 'bg-red-100 text-red-800',
}[p]);

const resumenProductos = (venta) =>
    (venta.productos ?? []).map((p) => `${p.pivot.cantidad} × ${p.nombre}`).join(', ');

const estadoInicial = () => props.estados.find((e) => e.nombre === 'Pendiente')?.id ?? props.estados[0]?.id ?? '';

const horaActual = () => new Date().toTimeString().slice(0, 5);

const lineaVacia = () => ({ id: '', cantidad: 1, precio_unitario: 0, descuento_porcentaje: 0 });

const form = useForm({
    id: null,
    tipo: 'venta',
    fecha: hoyISO(),
    hora: '',
    cliente_id: '',
    productos: [lineaVacia()],
    estado: estadoInicial(),
    descuento_tipo: 'porcentaje',
    descuento_valor: 0,
    cupon: '',
    tipo_entrega: 'tienda',
    costo_envio: 0,
    direccion_entrega: '',
    fecha_entrega: '',
    forma_pago: 'contado',
    metodo_pago: 'efectivo',
    abono_inicial: 0,
    fecha_vencimiento: '',
    valida_hasta: '',
    notas: '',
});

// ---- Resumen (calculado en el servidor) ----
const cartera = computed(() => props.resumen);
const totalFiltrado = computed(() => aNumero(props.resumen.totalFiltrado));

// ---- Cálculo del formulario (mismo orden que el servidor) ----
const productoPorId = (id) => props.productos.find((p) => p.id === id);
const clientePorId = (id) => props.clientes.find((c) => c.id === id);

const esCotizacionForm = computed(() => form.tipo === 'cotizacion');
const estadoFormAnulado = computed(() =>
    props.estadosAnulados.includes(props.estados.find((e) => e.id === form.estado)?.nombre)
);
const aplicaStock = computed(() => !esCotizacionForm.value && !estadoFormAnulado.value);

/** Stock que puede usar esta venta: el disponible + lo que la venta editada ya tenía apartado. */
const stockDisponible = (productoId) => {
    const producto = productoPorId(productoId);
    if (!producto) return 0;
    let apartado = 0;
    if (editingVenta.value && !esAnulada(editingVenta.value) && !esCotizacion(editingVenta.value)) {
        apartado = editingVenta.value.productos.find((p) => p.id === productoId)?.pivot.cantidad ?? 0;
    }
    return producto.cantidadDisponible + apartado;
};

const cantidadPedida = (productoId) =>
    form.productos.filter((l) => l.id === productoId).reduce((s, l) => s + aNumero(l.cantidad), 0);

const lineaSinStock = (linea) =>
    aplicaStock.value && linea.id && cantidadPedida(linea.id) > stockDisponible(linea.id);

const subtotalLinea = (l) => redondear(aNumero(l.precio_unitario) * aNumero(l.cantidad) * (1 - aNumero(l.descuento_porcentaje) / 100));
const subtotalForm = computed(() => redondear(form.productos.reduce((s, l) => s + subtotalLinea(l), 0)));

const descuentoGlobal = computed(() =>
    form.descuento_tipo === 'porcentaje'
        ? redondear(subtotalForm.value * aNumero(form.descuento_valor) / 100)
        : redondear(Math.min(aNumero(form.descuento_valor), subtotalForm.value))
);
const baseCupon = computed(() => redondear(subtotalForm.value - descuentoGlobal.value));

const cuponAplicado = computed(() => {
    const codigo = form.cupon.trim().toLowerCase();
    if (!codigo) return { descuento: 0, mensaje: '' };

    const cupon = props.cupones.find((c) => c.codigo.toLowerCase() === codigo);
    const yaLoUsaba = editingVenta.value?.cupon?.codigo?.toLowerCase() === codigo;

    if (!cupon) {
        return yaLoUsaba
            ? { descuento: aNumero(editingVenta.value.descuento_cupon), mensaje: 'Se mantiene el cupón original de esta venta.', ok: true }
            : { descuento: 0, mensaje: 'El cupón no existe o no está activo.', ok: false };
    }

    if (!yaLoUsaba) {
        const hoy = hoyISO();
        if (cupon.vigente_desde && hoy < cupon.vigente_desde) return { descuento: 0, mensaje: 'El cupón todavía no está vigente.', ok: false };
        if (cupon.vigente_hasta && hoy > cupon.vigente_hasta) return { descuento: 0, mensaje: 'El cupón ya venció.', ok: false };
        if (baseCupon.value < aNumero(cupon.monto_minimo)) return { descuento: 0, mensaje: `Requiere una compra mínima de ${formatoMoneda(cupon.monto_minimo)}.`, ok: false };
        if (cupon.usos_maximos !== null && cupon.usos >= cupon.usos_maximos) return { descuento: 0, mensaje: 'El cupón alcanzó su límite de usos.', ok: false };
    }

    const bruto = cupon.tipo === 'porcentaje' ? baseCupon.value * aNumero(cupon.valor) / 100 : aNumero(cupon.valor);
    return { descuento: redondear(Math.min(bruto, baseCupon.value)), mensaje: `Cupón aplicado: ${cupon.descripcion || cupon.codigo}`, ok: true };
});

const envioForm = computed(() => (form.tipo_entrega === 'domicilio' ? aNumero(form.costo_envio) : 0));
const totalForm = computed(() => redondear(baseCupon.value - cuponAplicado.value.descuento + envioForm.value));

const erroresProductos = computed(() =>
    Object.entries(form.errors)
        .filter(([campo]) => campo === 'productos' || campo.startsWith('productos.'))
        .map(([, mensaje]) => mensaje)
);

// Al elegir producto se fija el precio vigente en la línea.
const elegirProducto = (linea) => {
    linea.precio_unitario = aNumero(productoPorId(linea.id)?.precio);
};

// Al elegir cliente en una venta nueva se sugiere su descuento habitual.
watch(() => form.cliente_id, (id) => {
    if (form.id) return;
    const cliente = clientePorId(id);
    if (cliente) {
        form.descuento_tipo = 'porcentaje';
        form.descuento_valor = aNumero(cliente.descuento_habitual);
    }
});

const clienteForm = computed(() => clientePorId(form.cliente_id));

const abrirNuevo = (tipo = 'venta') => {
    editingVenta.value = null;
    form.clearErrors();
    form.reset();
    form.tipo = tipo;
    form.fecha = hoyISO();
    form.hora = horaActual();
    form.productos = [lineaVacia()];
    form.estado = estadoInicial();
    showModal.value = true;
};

const abrirEdicion = (venta) => {
    editingVenta.value = venta;
    form.clearErrors();
    form.id = venta.id;
    form.tipo = venta.tipo;
    form.fecha = String(venta.fecha).slice(0, 10);
    form.hora = venta.hora ? String(venta.hora).slice(0, 5) : '';
    form.cliente_id = venta.cliente_id;
    form.productos = venta.productos.map((p) => ({
        id: p.id,
        cantidad: p.pivot.cantidad,
        precio_unitario: aNumero(p.pivot.precio_unitario ?? p.precio),
        descuento_porcentaje: aNumero(p.pivot.descuento_porcentaje),
    }));
    form.estado = estadoDe(venta)?.id ?? estadoInicial();
    form.descuento_tipo = venta.descuento_tipo ?? 'porcentaje';
    form.descuento_valor = aNumero(venta.descuento_valor);
    form.cupon = venta.cupon?.codigo ?? '';
    form.tipo_entrega = venta.tipo_entrega ?? 'tienda';
    form.costo_envio = aNumero(venta.costo_envio);
    form.direccion_entrega = venta.direccion_entrega ?? '';
    form.fecha_entrega = venta.fecha_entrega ?? '';
    form.forma_pago = venta.forma_pago ?? 'contado';
    form.metodo_pago = venta.pagos?.length ? venta.pagos[0].metodo : '';
    form.abono_inicial = 0;
    form.fecha_vencimiento = venta.fecha_vencimiento ?? '';
    form.valida_hasta = venta.valida_hasta ?? '';
    form.notas = venta.notas ?? '';
    detalleId.value = null;
    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
    form.reset();
    form.clearErrors();
    editingVenta.value = null;
};

const submitForm = () => {
    const opciones = { preserveScroll: true, onSuccess: () => closeModal() };
    form.transform((d) => ({
        ...d,
        estado: d.tipo === 'cotizacion' ? null : d.estado,
        hora: d.hora || null,
        cupon: d.cupon.trim() || null,
        fecha_entrega: d.fecha_entrega || null,
        fecha_vencimiento: d.fecha_vencimiento || null,
        valida_hasta: d.valida_hasta || null,
        metodo_pago: d.metodo_pago || null,
        costo_envio: d.tipo_entrega === 'domicilio' ? aNumero(d.costo_envio) : 0,
        abono_inicial: aNumero(d.abono_inicial),
        descuento_valor: aNumero(d.descuento_valor),
    }));
    if (form.id) {
        form.put(route('ventas.update', form.id), opciones);
    } else {
        form.post(route('ventas.store'), opciones);
    }
};

const addProducto = () => form.productos.push(lineaVacia());
const removeProducto = (index) => {
    if (form.productos.length > 1) form.productos.splice(index, 1);
};

const deleteVenta = (venta) => {
    const aviso = esAnulada(venta) || esCotizacion(venta) ? '' : ' Los productos se devolverán al inventario.';
    if (confirm(`¿Eliminar ${esCotizacion(venta) ? 'la cotización' : 'la venta'} del ${formatoFecha(venta.fecha)} a ${venta.cliente?.nombre ?? 'cliente'}?${aviso}`)) {
        router.delete(route('ventas.destroy', venta.id), { preserveScroll: true });
    }
};

const cambiandoEstado = ref(null);
const cambiarEstado = async (venta, estadoId) => {
    cambiandoEstado.value = venta.id;
    try {
        await axios.put(route('ventas.updateEstado', venta.id), { estado: estadoId });
        router.reload({ only: ['ventas', 'resumen', 'productos', 'ventasPorMes'], preserveScroll: true });
    } catch (error) {
        alert(error.response?.data?.error ?? 'No se pudo cambiar el estado de la venta.');
        router.reload({ only: ['ventas', 'resumen'], preserveScroll: true });
    } finally {
        cambiandoEstado.value = null;
    }
};

// ---- Detalle, abonos y conversión ----
const detalle = computed(() => props.ventas.data.find((v) => v.id === detalleId.value) ?? null);

const pagoForm = useForm({ monto: 0, fecha: hoyISO(), metodo: 'efectivo', referencia: '' });

const abrirDetalle = (venta) => {
    detalleId.value = venta.id;
    pagoForm.clearErrors();
    pagoForm.monto = aNumero(venta.saldo);
    pagoForm.fecha = hoyISO();
    pagoForm.metodo = 'efectivo';
    pagoForm.referencia = '';
};

const registrarAbono = () => {
    pagoForm.post(route('ventas.pagos.store', detalleId.value), {
        preserveScroll: true,
        onSuccess: () => {
            pagoForm.monto = aNumero(detalle.value?.saldo);
            pagoForm.referencia = '';
        },
    });
};

const eliminarAbono = (pago) => {
    if (confirm(`¿Eliminar el abono de ${formatoMoneda(pago.monto)} del ${formatoFecha(pago.fecha)}?`)) {
        router.delete(route('ventas.pagos.destroy', { venta: detalleId.value, pago: pago.id }), { preserveScroll: true });
    }
};

const convertir = (tipo) => {
    const v = detalle.value;
    const nombre = tipo === 'venta' ? 'venta' : 'pedido por encargo';
    const avisos = [];
    if (v.valida_hasta && v.valida_hasta < hoyISO()) avisos.push(`La cotización venció el ${formatoFecha(v.valida_hasta)}.`);
    const cambios = v.productos
        .filter((p) => Math.abs(aNumero(p.pivot.precio_unitario) - aNumero(p.precio)) > 0.004)
        .map((p) => `• ${p.nombre}: cotizado a ${formatoMoneda(p.pivot.precio_unitario)}, precio actual ${formatoMoneda(p.precio)}`);
    if (cambios.length) avisos.push(`Estos precios cambiaron desde que se cotizó:\n${cambios.join('\n')}`);

    const mensaje = `¿Convertir esta cotización en ${nombre}? Se descontarán los productos del inventario.`
        + (avisos.length ? `\n\n⚠ ${avisos.join('\n\n')}\n\nSe respetarán los precios de la cotización.` : '');
    if (confirm(mensaje)) {
        router.post(route('ventas.convertir', detalleId.value), { tipo, forzar: true }, {
            preserveScroll: true,
            onSuccess: () => { detalleId.value = null; },
            onError: (errores) => alert(Object.values(errores)[0]),
        });
    }
};

// ---- PDF para el cliente (cotización, pedido o comprobante) ----
const empresa = usePage().props.empresa ?? {};
const generandoPdf = ref(false);
const descargarPdf = async (venta) => {
    generandoPdf.value = true;
    try {
        await descargarDocumentoPdf({ venta, empresa });
    } catch (e) {
        alert('No se pudo generar el PDF.');
    } finally {
        generandoPdf.value = false;
    }
};
const textoPdf = (venta) => (venta.tipo === 'cotizacion' ? 'Descargar cotización PDF' : venta.tipo === 'encargo' ? 'Descargar pedido PDF' : 'Descargar comprobante PDF');

const descuentosVenta = (v) => aNumero(v.descuento_monto) + aNumero(v.descuento_cupon);
const lineaDetalle = (p) => redondear(aNumero(p.pivot.precio_unitario ?? p.precio) * aNumero(p.pivot.cantidad) * (1 - aNumero(p.pivot.descuento_porcentaje) / 100));
const descuentoLineas = (v) => redondear(v.productos.reduce((s, p) => s + aNumero(p.pivot.precio_unitario ?? p.precio) * aNumero(p.pivot.cantidad), 0) - aNumero(v.subtotal));

const hojasVentas = async () => {
    const todas = await listado.todasLasFilas();
    return ([{
        nombre: 'Ventas',
        titulo: 'Chocolatería · Registro de ventas, pedidos y cotizaciones',
        columnas: [
            { clave: 'fecha', titulo: 'Fecha', ancho: 13, alinear: 'center' },
            { clave: 'tipo', titulo: 'Tipo', ancho: 13, alinear: 'center' },
            { clave: 'cliente', titulo: 'Cliente', ancho: 28 },
            { clave: 'productos', titulo: 'Productos', ancho: 48 },
            { clave: 'subtotal', titulo: 'Subtotal', formato: 'moneda', ancho: 14 },
            { clave: 'descuentos', titulo: 'Descuentos', formato: 'moneda', ancho: 14 },
            { clave: 'cupon', titulo: 'Cupón', ancho: 14, alinear: 'center' },
            { clave: 'envio', titulo: 'Envío', formato: 'moneda', ancho: 12 },
            { clave: 'total', titulo: 'Total', formato: 'moneda', ancho: 14 },
            { clave: 'pagado', titulo: 'Pagado', formato: 'moneda', ancho: 14 },
            { clave: 'saldo', titulo: 'Saldo', formato: 'moneda', ancho: 14 },
            { clave: 'pago', titulo: 'Estado de pago', ancho: 16, alinear: 'center' },
            { clave: 'forma', titulo: 'Forma de pago', ancho: 14, alinear: 'center' },
            { clave: 'vence', titulo: 'Vencimiento', ancho: 13, alinear: 'center' },
            { clave: 'entrega', titulo: 'Entrega', ancho: 18, alinear: 'center' },
            { clave: 'fechaEntrega', titulo: 'Fecha de entrega', ancho: 15, alinear: 'center' },
            { clave: 'estado', titulo: 'Estado', ancho: 14, alinear: 'center' },
            { clave: 'usuario', titulo: 'Registrada por', ancho: 20 },
        ],
        filas: todas.map((v) => ({
            fecha: formatoFecha(v.fecha),
            tipo: TIPOS[v.tipo],
            cliente: v.cliente?.nombre ?? '',
            productos: resumenProductos(v),
            subtotal: aNumero(v.subtotal),
            descuentos: descuentosVenta(v),
            cupon: v.cupon?.codigo ?? '',
            envio: aNumero(v.costo_envio),
            total: aNumero(v.total),
            pagado: esCotizacion(v) ? 0 : aNumero(v.pagado),
            saldo: esCotizacion(v) || esAnulada(v) ? 0 : aNumero(v.saldo),
            pago: estadoPago(v) ?? '—',
            forma: esCotizacion(v) ? '—' : v.forma_pago === 'credito' ? 'Crédito' : 'Contado',
            vence: v.fecha_vencimiento ? formatoFecha(v.fecha_vencimiento) : '',
            entrega: ENTREGAS[v.tipo_entrega] ?? '',
            fechaEntrega: v.fecha_entrega ? formatoFecha(v.fecha_entrega) : '',
            estado: esCotizacion(v) ? 'Cotización' : estadoDe(v)?.nombre ?? 'Sin estado',
            usuario: v.usuario?.name ?? '',
        })),
    }]);
};

// ---- Gráfico ----
const hayVentasEnGrafico = computed(() => props.ventasPorMes.some((m) => aNumero(m.total) > 0));

const chartData = computed(() => ({
    labels: props.ventasPorMes.map((m) => m.etiqueta),
    datasets: [{
        label: 'Ventas (Q)',
        data: props.ventasPorMes.map((m) => aNumero(m.total)),
        fill: true,
        borderColor: '#257de0',
        backgroundColor: 'rgba(37, 125, 224, 0.12)',
        tension: 0.25,
    }],
}));

const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: { callbacks: { label: (ctx) => formatoMoneda(ctx.parsed.y) } },
    },
    scales: { y: { beginAtZero: true, ticks: { callback: (v) => formatoMoneda(v) } } },
};
</script>

<template>
    <AppLayout title="Gestión de Ventas">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Gestión de Ventas
            </h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div class="bg-white overflow-hidden shadow-xl sm:rounded-lg p-6">
                    <!-- Resumen de cartera -->
                    <div class="mb-4 grid grid-cols-2 lg:grid-cols-4 gap-3">
                        <div class="rounded-lg border border-gray-200 p-3">
                            <p class="text-xs text-gray-500 uppercase">Por cobrar</p>
                            <p class="text-xl font-bold tabular-nums">{{ formatoMoneda(cartera.porCobrar) }}</p>
                            <p class="text-xs text-gray-500">{{ cartera.cantidad }} venta(s) con saldo</p>
                        </div>
                        <div class="rounded-lg border p-3" :class="cartera.vencido > 0 ? 'border-red-300 bg-red-50' : 'border-gray-200'">
                            <p class="text-xs text-gray-500 uppercase">Saldo vencido</p>
                            <p class="text-xl font-bold tabular-nums" :class="cartera.vencido > 0 ? 'text-red-700' : ''">{{ formatoMoneda(cartera.vencido) }}</p>
                            <p class="text-xs text-gray-500">Créditos fuera de plazo</p>
                        </div>
                        <div class="rounded-lg border border-gray-200 p-3">
                            <p class="text-xs text-gray-500 uppercase">Pedidos por entregar</p>
                            <p class="text-xl font-bold tabular-nums">{{ cartera.encargos }}</p>
                            <p class="text-xs text-gray-500">Encargos con entrega próxima</p>
                        </div>
                        <div class="rounded-lg border border-gray-200 p-3">
                            <p class="text-xs text-gray-500 uppercase">Cotizaciones abiertas</p>
                            <p class="text-xl font-bold tabular-nums">{{ cartera.cotizaciones }}</p>
                            <p class="text-xs text-gray-500">Vigentes, sin convertir</p>
                        </div>
                    </div>

                    <div class="mb-4 flex flex-wrap gap-2 justify-between">
                        <div class="flex flex-wrap gap-2">
                            <button type="button" @click="abrirNuevo('venta')" :class="boton">Agregar Venta</button>
                            <button type="button" @click="abrirNuevo('encargo')"
                                class="inline-flex items-center px-4 py-2 bg-purple-700 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-purple-600 transition">
                                Pedido por encargo
                            </button>
                            <button type="button" @click="abrirNuevo('cotizacion')"
                                class="inline-flex items-center px-4 py-2 bg-sky-700 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-sky-600 transition">
                                Cotización
                            </button>
                        </div>
                        <ExportarMenu :hojas="hojasVentas" archivo="ventas" :disabled="!ventas.total" />
                    </div>

                    <div class="mb-4 grid grid-cols-1 md:grid-cols-4 lg:grid-cols-9 gap-3">
                        <input v-model="f.search" type="text" placeholder="Buscar cliente o producto..." :class="input" class="!mt-0 lg:col-span-2" />
                        <select v-model="f.cliente_id" :class="input" class="!mt-0">
                            <option value="">Todos los clientes</option>
                            <option v-for="cliente in clientes" :key="cliente.id" :value="cliente.id">{{ cliente.nombre }}</option>
                        </select>
                        <select v-model="f.tipo" :class="input" class="!mt-0">
                            <option value="">Todos los tipos</option>
                            <option v-for="(etiqueta, clave) in TIPOS" :key="clave" :value="clave">{{ etiqueta }}</option>
                        </select>
                        <select v-model="f.estado_id" :class="input" class="!mt-0">
                            <option value="">Todos los estados</option>
                            <option v-for="estado in estados" :key="estado.id" :value="estado.id">{{ estado.nombre }}</option>
                        </select>
                        <select v-model="f.pago" :class="input" class="!mt-0">
                            <option value="">Todos los pagos</option>
                            <option v-for="p in ['Pagada', 'Parcial', 'Sin pagar', 'Vencida']" :key="p" :value="p">{{ p }}</option>
                        </select>
                        <div class="flex gap-2 md:col-span-2">
                            <input v-model="f.desde" type="date" title="Desde" :class="input" class="!mt-0" />
                            <input v-model="f.hasta" type="date" title="Hasta" :min="f.desde || undefined" :class="input" class="!mt-0" />
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="bg-gray-100 text-gray-600 uppercase text-sm leading-normal">
                                    <th v-for="col in columnas" :key="col.clave" @click="col.clave !== 'productos' && tabla.changeSort(col.clave)"
                                        class="py-3 px-4 text-left cursor-pointer select-none">
                                        {{ col.etiqueta }}
                                        <span v-if="tabla.sortColumn.value === col.clave">
                                            {{ tabla.sortDirection.value === 'asc' ? '▲' : '▼' }}
                                        </span>
                                    </th>
                                    <th class="py-3 px-4 text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="text-gray-600 text-sm font-light">
                                <tr v-if="!tabla.paginadas.value.length">
                                    <td :colspan="columnas.length + 1" class="py-8 text-center text-gray-500">
                                        <template v-if="listado.filtrosActivos.value">Ningún registro coincide con los filtros.</template>
                                        <template v-else-if="!clientes.length || !productos.length">
                                            Para registrar ventas primero necesitas
                                            <Link v-if="!clientes.length" :href="route('clientes')" class="text-indigo-600 underline">clientes</Link>
                                            <span v-if="!clientes.length && !productos.length"> y </span>
                                            <Link v-if="!productos.length" :href="route('productos')" class="text-indigo-600 underline">productos</Link>.
                                        </template>
                                        <template v-else>Aún no hay ventas. Usa "Agregar Venta" para registrar la primera.</template>
                                    </td>
                                </tr>
                                <tr v-for="venta in tabla.paginadas.value" :key="venta.id"
                                    class="border-b border-gray-200 hover:bg-gray-100"
                                    :class="{ 'opacity-60': esAnulada(venta) }">
                                    <td class="py-3 px-4 text-left whitespace-nowrap">{{ formatoFecha(venta.fecha) }}</td>
                                    <td class="py-3 px-4 text-left whitespace-nowrap">
                                        <span class="px-2 py-1 rounded-full text-xs font-semibold" :class="colorTipo(venta.tipo)">{{ TIPOS[venta.tipo] }}</span>
                                    </td>
                                    <td class="py-3 px-4 text-left whitespace-nowrap">{{ venta.cliente?.nombre ?? 'N/A' }}</td>
                                    <td class="py-3 px-4 text-left max-w-[13rem] truncate" :title="resumenProductos(venta)">{{ resumenProductos(venta) || '—' }}</td>
                                    <td class="py-3 px-4 text-left whitespace-nowrap" :class="{ 'line-through': esAnulada(venta) }">
                                        {{ formatoMoneda(venta.total) }}
                                        <span v-if="descuentosVenta(venta) > 0" class="ml-1 text-xs text-green-700" title="Incluye descuentos">(dto.)</span>
                                    </td>
                                    <td class="py-3 px-4 text-left whitespace-nowrap">
                                        <template v-if="estadoPago(venta)">
                                            <span class="px-2 py-1 rounded-full text-xs font-semibold" :class="colorPago(estadoPago(venta))">{{ estadoPago(venta) }}</span>
                                            <span v-if="aNumero(venta.saldo) > 0.004" class="ml-1 text-xs text-gray-500">{{ formatoMoneda(venta.saldo) }}</span>
                                        </template>
                                        <span v-else class="text-gray-400">—</span>
                                    </td>
                                    <td class="py-3 px-4 text-left whitespace-nowrap">
                                        <span v-if="esCotizacion(venta)" class="text-xs text-gray-500">
                                            Válida hasta {{ venta.valida_hasta ? formatoFecha(venta.valida_hasta) : '—' }}
                                        </span>
                                        <select v-else :value="estadoDe(venta)?.id ?? ''" :disabled="cambiandoEstado === venta.id"
                                            @change="cambiarEstado(venta, Number($event.target.value))"
                                            class="text-xs font-semibold rounded-full border-0 py-1 pl-3 pr-8 focus:ring-2 focus:ring-indigo-300"
                                            :class="colorEstado(estadoDe(venta)?.nombre)" title="Cambiar estado">
                                            <option v-if="!estadoDe(venta)" value="" disabled>Sin estado</option>
                                            <option v-for="estado in estados" :key="estado.id" :value="estado.id">{{ estado.nombre }}</option>
                                        </select>
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <div class="flex item-center justify-center">
                                            <button type="button" title="Ver detalle y abonos" @click="abrirDetalle(venta)"
                                                class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                </svg>
                                            </button>
                                            <button type="button" title="Editar" @click="abrirEdicion(venta)"
                                                class="w-4 mr-2 transform hover:text-purple-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                                </svg>
                                            </button>
                                            <button type="button" title="Eliminar" @click="deleteVenta(venta)"
                                                class="w-4 mr-2 transform hover:text-red-500 hover:scale-110">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot v-if="ventas.total">
                                <tr class="text-sm text-gray-700">
                                    <td colspan="4" class="py-3 px-4 text-right font-semibold">Total (sin canceladas, reembolsadas ni cotizaciones):</td>
                                    <td class="py-3 px-4 font-bold">{{ formatoMoneda(totalFiltrado) }}</td>
                                    <td colspan="3"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <Paginacion :pagina="tabla.currentPage.value" :total="tabla.totalPages.value"
                        :registros="ventas.total" @cambiar="tabla.irAPagina" />

                    <div class="mt-8">
                        <h3 class="text-lg font-semibold mb-4">Ventas de los últimos 12 meses</h3>
                        <div class="relative" style="height: 300px;">
                            <Line :data="chartData" :options="chartOptions" />
                            <div v-if="!hayVentasEnGrafico"
                                class="absolute inset-0 flex items-center justify-center bg-white/80 text-gray-500 text-sm">
                                No hay ventas válidas en los últimos 12 meses.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Formulario de venta / pedido / cotización -->
        <JetDialogModal :show="showModal" @close="closeModal" max-width="3xl">
            <template #title>
                {{ form.id ? 'Editar' : 'Nueva' }} {{ { venta: 'venta', encargo: 'pedido por encargo', cotizacion: 'cotización' }[form.tipo] }}
            </template>

            <template #content>
                <form @submit.prevent="submitForm">
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 mb-4">
                        <div>
                            <JetInputLabel for="tipo" value="Tipo *" />
                            <select id="tipo" v-model="form.tipo" :class="input">
                                <option v-for="(etiqueta, clave) in TIPOS" :key="clave" :value="clave">{{ etiqueta }}</option>
                            </select>
                            <JetInputError :message="form.errors.tipo" class="mt-2" />
                        </div>
                        <div>
                            <JetInputLabel for="fecha" value="Fecha y hora *" />
                            <div class="flex gap-2">
                                <input id="fecha" v-model="form.fecha" type="date" :max="hoyISO()" :class="input" required />
                                <input id="hora" v-model="form.hora" type="time" :class="input" class="!w-28" title="Hora real de la venta (para el reporte por hora)" />
                            </div>
                            <JetInputError :message="form.errors.fecha || form.errors.hora" class="mt-2" />
                        </div>
                        <div>
                            <JetInputLabel for="cliente" value="Cliente *" />
                            <select id="cliente" v-model="form.cliente_id" :class="input" required>
                                <option value="" disabled>Selecciona un cliente</option>
                                <option v-for="cliente in clientes" :key="cliente.id" :value="cliente.id">{{ cliente.nombre }}</option>
                            </select>
                            <JetInputError :message="form.errors.cliente_id" class="mt-2" />
                        </div>
                        <div v-if="!esCotizacionForm">
                            <JetInputLabel for="estado" value="Estado *" />
                            <select id="estado" v-model="form.estado" :class="input" required>
                                <option v-for="estado in estados" :key="estado.id" :value="estado.id">{{ estado.nombre }}</option>
                            </select>
                            <JetInputError :message="form.errors.estado" class="mt-2" />
                        </div>
                        <div v-else>
                            <JetInputLabel for="valida" value="Válida hasta" />
                            <input id="valida" v-model="form.valida_hasta" type="date" :min="form.fecha" :class="input" />
                            <JetInputError :message="form.errors.valida_hasta" class="mt-2" />
                        </div>
                    </div>
                    <p v-if="clienteForm && (clienteForm.descuento_habitual > 0 || clienteForm.dias_credito > 0)" class="mb-3 text-xs text-indigo-700">
                        {{ clienteForm.nombre }}:
                        <span v-if="clienteForm.descuento_habitual > 0">descuento habitual {{ aNumero(clienteForm.descuento_habitual) }}% (ya sugerido abajo)</span>
                        <span v-if="clienteForm.descuento_habitual > 0 && clienteForm.dias_credito > 0"> · </span>
                        <span v-if="clienteForm.dias_credito > 0">{{ clienteForm.dias_credito }} días de crédito</span>
                    </p>
                    <p v-if="esCotizacionForm" class="mb-3 text-xs text-sky-700">
                        Una cotización no descuenta inventario ni cuenta como venta hasta que la conviertas.
                    </p>
                    <p v-else-if="estadoFormAnulado" class="mb-3 text-xs text-amber-700">
                        Las ventas canceladas o reembolsadas no descuentan inventario ni cuentan en el dashboard.
                    </p>

                    <!-- Productos -->
                    <div class="mb-4">
                        <JetInputLabel value="Productos *" />
                        <div class="hidden sm:grid grid-cols-12 gap-2 mt-2 text-xs text-gray-500 uppercase">
                            <span class="col-span-4">Producto</span>
                            <span class="col-span-2">Cantidad</span>
                            <span class="col-span-2">Precio (Q)</span>
                            <span class="col-span-1">Desc. %</span>
                            <span class="col-span-2 text-right">Subtotal</span>
                        </div>
                        <div v-for="(linea, index) in form.productos" :key="index" class="grid grid-cols-12 gap-2 items-center mt-2">
                            <select v-model="linea.id" @change="elegirProducto(linea)"
                                class="col-span-12 sm:col-span-4" :class="[inputChico, { 'border-red-500': lineaSinStock(linea) }]" required>
                                <option value="" disabled>Selecciona un producto</option>
                                <option v-for="p in productos" :key="p.id" :value="p.id"
                                    :disabled="aplicaStock && stockDisponible(p.id) <= 0 && linea.id !== p.id">
                                    {{ p.nombre }} (stock: {{ stockDisponible(p.id) }})
                                </option>
                            </select>
                            <input v-model.number="linea.cantidad" type="number" min="1" step="1"
                                class="col-span-4 sm:col-span-2" :class="[inputChico, { 'border-red-500': lineaSinStock(linea) }]" required />
                            <input v-model.number="linea.precio_unitario" type="number" min="0" step="0.01"
                                class="col-span-4 sm:col-span-2" :class="inputChico" title="Precio de esta línea (se guarda en la venta)" required />
                            <input v-model.number="linea.descuento_porcentaje" type="number" min="0" max="100" step="0.01"
                                class="col-span-4 sm:col-span-1" :class="inputChico" title="Descuento de esta línea (%)" />
                            <span class="col-span-8 sm:col-span-2 text-right text-sm font-semibold">{{ formatoMoneda(subtotalLinea(linea)) }}</span>
                            <button type="button" @click="removeProducto(index)" :disabled="form.productos.length === 1"
                                class="col-span-1 text-red-600 hover:text-red-900 disabled:opacity-30 text-sm" title="Quitar línea">✕</button>
                            <p v-if="lineaSinStock(linea)" class="col-span-12 text-xs text-red-600">
                                Solo hay {{ stockDisponible(linea.id) }} disponible(s).
                            </p>
                            <p v-else-if="linea.id && aNumero(linea.precio_unitario) !== aNumero(productoPorId(linea.id)?.precio)" class="col-span-12 text-xs text-gray-500">
                                Precio de lista: {{ formatoMoneda(productoPorId(linea.id)?.precio) }}
                            </p>
                        </div>
                        <button type="button" @click="addProducto" class="mt-2 text-sm text-indigo-600 hover:text-indigo-900">
                            + Agregar producto
                        </button>
                        <JetInputError v-for="(mensaje, i) in erroresProductos" :key="i" :message="mensaje" class="mt-2" />
                    </div>

                    <!-- Descuentos -->
                    <div class="mb-4 grid grid-cols-1 sm:grid-cols-3 gap-4 rounded-md bg-gray-50 p-3">
                        <div>
                            <JetInputLabel value="Descuento sobre el total" />
                            <div class="flex gap-2">
                                <select v-model="form.descuento_tipo" :class="input" class="!w-24">
                                    <option value="porcentaje">%</option>
                                    <option value="monto">Q</option>
                                </select>
                                <input v-model.number="form.descuento_valor" type="number" min="0" step="0.01" :class="input" />
                            </div>
                            <JetInputError :message="form.errors.descuento_valor" class="mt-2" />
                        </div>
                        <div class="sm:col-span-2">
                            <JetInputLabel for="cupon" value="Cupón" />
                            <input id="cupon" v-model="form.cupon" type="text" maxlength="40" :class="input" class="uppercase" placeholder="Código del cupón (opcional)" />
                            <p v-if="cuponAplicado.mensaje" class="mt-1 text-xs" :class="cuponAplicado.ok ? 'text-green-700' : 'text-red-600'">
                                {{ cuponAplicado.mensaje }}
                            </p>
                            <JetInputError :message="form.errors.cupon" class="mt-2" />
                        </div>
                    </div>

                    <!-- Entrega -->
                    <div class="mb-4 grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <JetInputLabel for="entrega" value="Tipo de entrega *" />
                            <select id="entrega" v-model="form.tipo_entrega" :class="input">
                                <option v-for="(etiqueta, clave) in ENTREGAS" :key="clave" :value="clave">{{ etiqueta }}</option>
                            </select>
                            <JetInputError :message="form.errors.tipo_entrega" class="mt-2" />
                        </div>
                        <div v-if="form.tipo_entrega === 'domicilio'">
                            <JetInputLabel for="envio" value="Costo de envío (Q)" />
                            <input id="envio" v-model.number="form.costo_envio" type="number" min="0" step="0.01" :class="input" />
                            <JetInputError :message="form.errors.costo_envio" class="mt-2" />
                        </div>
                        <div v-if="form.tipo === 'encargo' || form.tipo_entrega !== 'tienda'">
                            <JetInputLabel for="fentrega" :value="form.tipo === 'encargo' ? 'Fecha de entrega *' : 'Fecha de entrega'" />
                            <input id="fentrega" v-model="form.fecha_entrega" type="date" :min="form.fecha" :class="input" />
                            <JetInputError :message="form.errors.fecha_entrega" class="mt-2" />
                        </div>
                        <div v-if="form.tipo_entrega === 'domicilio'" class="sm:col-span-3">
                            <JetInputLabel for="direccion" value="Dirección de entrega *" />
                            <input id="direccion" v-model="form.direccion_entrega" type="text" maxlength="500" :class="input" placeholder="Zona, calle, número y referencias" />
                            <JetInputError :message="form.errors.direccion_entrega" class="mt-2" />
                        </div>
                    </div>

                    <!-- Pago -->
                    <div v-if="!esCotizacionForm" class="mb-4 grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <JetInputLabel for="forma" value="Forma de pago *" />
                            <select id="forma" v-model="form.forma_pago" :class="input">
                                <option value="contado">Contado</option>
                                <option value="credito">Crédito (con saldo y abonos)</option>
                            </select>
                            <JetInputError :message="form.errors.forma_pago" class="mt-2" />
                        </div>
                        <div v-if="form.forma_pago === 'contado'">
                            <JetInputLabel for="metodo" value="Método de pago" />
                            <select id="metodo" v-model="form.metodo_pago" :class="input">
                                <option value="">Aún sin pagar</option>
                                <option v-for="m in metodosPago" :key="m" :value="m">{{ METODOS[m] }}</option>
                            </select>
                            <JetInputError :message="form.errors.metodo_pago" class="mt-2" />
                        </div>
                        <template v-else>
                            <div>
                                <JetInputLabel for="vence" value="Vence el" />
                                <input id="vence" v-model="form.fecha_vencimiento" type="date" :min="form.fecha" :class="input" />
                                <p class="mt-1 text-xs text-gray-500">Vacío = según los días de crédito del cliente (30 por defecto).</p>
                                <JetInputError :message="form.errors.fecha_vencimiento" class="mt-2" />
                            </div>
                            <div v-if="!form.id">
                                <JetInputLabel for="abono" value="Abono inicial / anticipo (Q)" />
                                <div class="flex gap-2">
                                    <input id="abono" v-model.number="form.abono_inicial" type="number" min="0" step="0.01" :class="input" />
                                    <select v-model="form.metodo_pago" :class="input" class="!w-36" title="Método del abono">
                                        <option v-for="m in metodosPago" :key="m" :value="m">{{ METODOS[m] }}</option>
                                    </select>
                                </div>
                                <JetInputError :message="form.errors.abono_inicial" class="mt-2" />
                            </div>
                            <p v-else class="text-xs text-gray-500 self-end">Los abonos se registran en el detalle de la venta (icono del ojo).</p>
                        </template>
                        <JetInputError :message="form.errors.total" class="sm:col-span-3" />
                    </div>

                    <div class="mb-4">
                        <JetInputLabel for="notas" value="Notas" />
                        <textarea id="notas" v-model="form.notas" rows="2" maxlength="1000" :class="input" placeholder="Dedicatoria, empaque, indicaciones del pedido..."></textarea>
                        <JetInputError :message="form.errors.notas" class="mt-2" />
                    </div>

                    <!-- Totales -->
                    <div class="ml-auto max-w-xs space-y-1 text-sm">
                        <div class="flex justify-between"><span>Subtotal (con descuentos de línea)</span><span class="tabular-nums">{{ formatoMoneda(subtotalForm) }}</span></div>
                        <div v-if="descuentoGlobal > 0" class="flex justify-between text-green-700"><span>Descuento</span><span class="tabular-nums">− {{ formatoMoneda(descuentoGlobal) }}</span></div>
                        <div v-if="cuponAplicado.descuento > 0" class="flex justify-between text-green-700"><span>Cupón</span><span class="tabular-nums">− {{ formatoMoneda(cuponAplicado.descuento) }}</span></div>
                        <div v-if="envioForm > 0" class="flex justify-between"><span>Envío</span><span class="tabular-nums">{{ formatoMoneda(envioForm) }}</span></div>
                        <div class="flex justify-between border-t pt-1 text-lg font-bold"><span>Total</span><span class="tabular-nums">{{ formatoMoneda(totalForm) }}</span></div>
                    </div>
                    <p v-if="form.id && !esCotizacionForm" class="mt-2 text-right text-xs text-gray-500">
                        Las líneas conservan el precio guardado en la venta; cámbialo en la línea si quieres actualizarlo.
                    </p>
                </form>
            </template>

            <template #footer>
                <JetSecondaryButton @click="closeModal">Cancelar</JetSecondaryButton>
                <button type="button" class="ml-3" :class="boton" :disabled="form.processing" @click="submitForm">
                    {{ form.id ? 'Actualizar' : 'Guardar' }}
                </button>
            </template>
        </JetDialogModal>

        <!-- Detalle, abonos y conversión -->
        <JetDialogModal :show="!!detalle" @close="detalleId = null" max-width="3xl">
            <template #title>
                <template v-if="detalle">
                    {{ TIPOS[detalle.tipo] }} del {{ formatoFecha(detalle.fecha) }} · {{ detalle.cliente?.nombre }}
                </template>
            </template>

            <template #content>
                <div v-if="detalle" class="text-sm text-gray-700 space-y-4">
                    <div class="flex flex-wrap gap-2 items-center">
                        <span class="px-2 py-1 rounded-full text-xs font-semibold" :class="colorTipo(detalle.tipo)">{{ TIPOS[detalle.tipo] }}</span>
                        <span v-if="!esCotizacion(detalle)" class="px-2 py-1 rounded-full text-xs font-semibold" :class="colorEstado(estadoDe(detalle)?.nombre)">{{ estadoDe(detalle)?.nombre ?? 'Sin estado' }}</span>
                        <span v-if="estadoPago(detalle)" class="px-2 py-1 rounded-full text-xs font-semibold" :class="colorPago(estadoPago(detalle))">{{ estadoPago(detalle) }}</span>
                        <span v-if="esCotizacion(detalle)" class="text-xs text-gray-500">Válida hasta {{ detalle.valida_hasta ? formatoFecha(detalle.valida_hasta) : '—' }}</span>
                    </div>

                    <table class="w-full">
                        <thead>
                            <tr class="text-xs uppercase text-gray-500 border-b">
                                <th class="text-left py-1">Producto</th>
                                <th class="text-right py-1">Cant.</th>
                                <th class="text-right py-1">Precio</th>
                                <th class="text-right py-1">Desc.</th>
                                <th class="text-right py-1">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in detalle.productos" :key="p.id" class="border-b border-gray-100">
                                <td class="py-1">{{ p.nombre }}</td>
                                <td class="py-1 text-right">{{ p.pivot.cantidad }}</td>
                                <td class="py-1 text-right tabular-nums">{{ formatoMoneda(p.pivot.precio_unitario ?? p.precio) }}</td>
                                <td class="py-1 text-right">{{ aNumero(p.pivot.descuento_porcentaje) > 0 ? `${aNumero(p.pivot.descuento_porcentaje)}%` : '—' }}</td>
                                <td class="py-1 text-right tabular-nums">{{ formatoMoneda(lineaDetalle(p)) }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="ml-auto max-w-xs space-y-1">
                        <div class="flex justify-between"><span>Subtotal</span><span class="tabular-nums">{{ formatoMoneda(detalle.subtotal) }}</span></div>
                        <div v-if="aNumero(detalle.descuento_monto) > 0" class="flex justify-between text-green-700">
                            <span>Descuento {{ detalle.descuento_tipo === 'porcentaje' ? `(${aNumero(detalle.descuento_valor)}%)` : '' }}</span>
                            <span class="tabular-nums">− {{ formatoMoneda(detalle.descuento_monto) }}</span>
                        </div>
                        <div v-if="aNumero(detalle.descuento_cupon) > 0" class="flex justify-between text-green-700">
                            <span>Cupón {{ detalle.cupon?.codigo }}</span><span class="tabular-nums">− {{ formatoMoneda(detalle.descuento_cupon) }}</span>
                        </div>
                        <div v-if="aNumero(detalle.costo_envio) > 0" class="flex justify-between"><span>Envío</span><span class="tabular-nums">{{ formatoMoneda(detalle.costo_envio) }}</span></div>
                        <div class="flex justify-between border-t pt-1 text-base font-bold"><span>Total</span><span class="tabular-nums">{{ formatoMoneda(detalle.total) }}</span></div>
                        <template v-if="!esCotizacion(detalle)">
                            <div class="flex justify-between"><span>Pagado</span><span class="tabular-nums">{{ formatoMoneda(detalle.pagado) }}</span></div>
                            <div class="flex justify-between font-semibold" :class="aNumero(detalle.saldo) > 0.004 ? 'text-red-700' : 'text-green-700'">
                                <span>Saldo</span><span class="tabular-nums">{{ formatoMoneda(detalle.saldo) }}</span>
                            </div>
                        </template>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1 rounded-md bg-gray-50 p-3">
                        <p><strong>Entrega:</strong> {{ ENTREGAS[detalle.tipo_entrega] }}<span v-if="detalle.fecha_entrega"> · {{ formatoFecha(detalle.fecha_entrega) }}</span></p>
                        <p v-if="detalle.direccion_entrega"><strong>Dirección:</strong> {{ detalle.direccion_entrega }}</p>
                        <p v-if="!esCotizacion(detalle)"><strong>Forma de pago:</strong> {{ detalle.forma_pago === 'credito' ? 'Crédito' : 'Contado' }}<span v-if="detalle.fecha_vencimiento"> · vence {{ formatoFecha(detalle.fecha_vencimiento) }}</span></p>
                        <p><strong>Registrada por:</strong> {{ detalle.usuario?.name ?? '—' }}</p>
                        <p><strong>Creada:</strong> {{ formatoFechaHora(detalle.created_at) }}</p>
                        <p v-if="detalle.notas" class="sm:col-span-2"><strong>Notas:</strong> {{ detalle.notas }}</p>
                    </div>

                    <!-- Conversión de cotización -->
                    <div v-if="esCotizacion(detalle)" class="rounded-md border border-sky-200 bg-sky-50 p-3 flex flex-wrap gap-2 items-center">
                        <span class="text-sky-900 mr-auto">¿El cliente aceptó? Conviértela para descontar el inventario.</span>
                        <button type="button" @click="convertir('venta')" :class="boton">Convertir en venta</button>
                        <button type="button" @click="convertir('encargo')"
                            class="inline-flex items-center px-4 py-2 bg-purple-700 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-purple-600 transition">
                            Convertir en pedido
                        </button>
                    </div>

                    <!-- Abonos -->
                    <div v-else>
                        <h4 class="font-semibold mb-2">Pagos y abonos</h4>
                        <p v-if="!detalle.pagos?.length" class="text-gray-500">Aún no hay pagos registrados.</p>
                        <table v-else class="w-full mb-3">
                            <thead>
                                <tr class="text-xs uppercase text-gray-500 border-b">
                                    <th class="text-left py-1">Fecha</th>
                                    <th class="text-left py-1">Método</th>
                                    <th class="text-left py-1">Referencia</th>
                                    <th class="text-left py-1">Registró</th>
                                    <th class="text-right py-1">Monto</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="pago in detalle.pagos" :key="pago.id" class="border-b border-gray-100">
                                    <td class="py-1">{{ formatoFecha(pago.fecha) }}</td>
                                    <td class="py-1">{{ METODOS[pago.metodo] ?? pago.metodo }}</td>
                                    <td class="py-1">{{ pago.referencia || '—' }}</td>
                                    <td class="py-1">{{ pago.usuario?.name ?? '—' }}</td>
                                    <td class="py-1 text-right tabular-nums" :class="pago.es_reembolso ? 'text-red-700 font-semibold' : ''">{{ formatoMoneda(pago.monto) }}</td>
                                    <td class="py-1 text-right">
                                        <button v-if="!pago.es_reembolso" type="button" @click="eliminarAbono(pago)" class="text-red-600 hover:text-red-900" title="Eliminar abono">✕</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <form v-if="aNumero(detalle.saldo) > 0.004 && !esAnulada(detalle)" @submit.prevent="registrarAbono"
                            class="grid grid-cols-2 sm:grid-cols-5 gap-2 items-end rounded-md border border-gray-200 p-3">
                            <div>
                                <label class="text-xs text-gray-500">Monto (Q)</label>
                                <input v-model.number="pagoForm.monto" type="number" min="0.01" step="0.01" :max="detalle.saldo" :class="inputChico" class="w-full" required />
                            </div>
                            <div>
                                <label class="text-xs text-gray-500">Fecha</label>
                                <input v-model="pagoForm.fecha" type="date" :class="inputChico" class="w-full" required />
                            </div>
                            <div>
                                <label class="text-xs text-gray-500">Método</label>
                                <select v-model="pagoForm.metodo" :class="inputChico" class="w-full">
                                    <option v-for="m in metodosPago" :key="m" :value="m">{{ METODOS[m] }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="text-xs text-gray-500">Referencia</label>
                                <input v-model="pagoForm.referencia" type="text" maxlength="100" :class="inputChico" class="w-full" placeholder="No. de boleta..." />
                            </div>
                            <button type="submit" :disabled="pagoForm.processing" :class="boton" class="justify-center">Registrar abono</button>
                            <div class="col-span-2 sm:col-span-5">
                                <JetInputError :message="pagoForm.errors.monto || pagoForm.errors.fecha || pagoForm.errors.metodo" />
                            </div>
                        </form>
                    </div>
                </div>
            </template>

            <template #footer>
                <JetSecondaryButton @click="detalleId = null">Cerrar</JetSecondaryButton>
                <button v-if="detalle" type="button" :disabled="generandoPdf" @click="descargarPdf(detalle)"
                    class="ml-3 inline-flex items-center px-4 py-2 border rounded-md font-semibold text-xs uppercase tracking-widest transition disabled:opacity-40"
                    :class="detalle.tipo === 'cotizacion' ? 'bg-amber-600 border-transparent text-white hover:bg-amber-500' : 'bg-white border-gray-300 text-gray-700 hover:bg-gray-50'">
                    {{ generandoPdf ? 'Generando…' : textoPdf(detalle) }}
                </button>
                <button v-if="detalle" type="button" class="ml-3" :class="boton" @click="abrirEdicion(detalle)">Editar</button>
            </template>
        </JetDialogModal>
    </AppLayout>
</template>
