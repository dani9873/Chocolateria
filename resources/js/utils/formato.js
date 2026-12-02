const moneda = new Intl.NumberFormat('es-GT', { style: 'currency', currency: 'GTQ' });

/** '1 unidad' / '5 unidades' (otras unidades, como kg o L, no cambian). */
export const textoCantidad = (cantidad, unidad) => {
    const n = aNumero(cantidad);
    const u = unidad === 'unidades' ? 'unidad' : unidad;
    return `${n.toLocaleString('es-GT', { maximumFractionDigits: 2 })} ${u === 'unidad' && n !== 1 ? 'unidades' : u}`;
};

export const aNumero = (valor) => {
    const n = parseFloat(valor);
    return Number.isFinite(n) ? n : 0;
};

export const formatoMoneda = (valor) => moneda.format(aNumero(valor));

export const formatoNumero = (valor, decimales = 2) =>
    aNumero(valor).toLocaleString('es-GT', { minimumFractionDigits: 0, maximumFractionDigits: decimales });

/**
 * Fecha 'YYYY-MM-DD' (o ISO) a 'DD/MM/YYYY' sin conversión de zona horaria:
 * new Date('2026-12-01') se interpreta en UTC y en Guatemala mostraba el día anterior.
 */
export const formatoFecha = (valor) => {
    if (!valor) return '—';
    const [a, m, d] = String(valor).slice(0, 10).split('-');
    return d && m && a ? `${d}/${m}/${a}` : '—';
};

export const formatoFechaHora = (valor) => (valor ? new Date(valor).toLocaleString('es-GT') : '—');

/** Fecha de hoy en formato 'YYYY-MM-DD' según la hora local. */
export const hoyISO = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

/**
 * Devuelve 'YYYY-MM-DD' en hora local. Las fechas simples ('2026-12-01') se dejan tal cual;
 * los timestamps ISO en UTC (created_at) se convierten a la zona del navegador.
 */
const aFechaLocal = (valor) => {
    const texto = String(valor ?? '');
    if (!texto.includes('T')) return texto.slice(0, 10);
    const d = new Date(texto);
    if (Number.isNaN(d.getTime())) return '';
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

/** Compara solo la fecha (inclusive en ambos extremos); los extremos vacíos no filtran. */
export const fechaEnRango = (valor, inicio, fin) => {
    const fecha = aFechaLocal(valor);
    if (!fecha) return !inicio && !fin;
    return (!inicio || fecha >= inicio) && (!fin || fecha <= fin);
};

export { descargarLibro } from './excel';

export const TIPOS_CLIENTE = {
    consumidor_final: 'Consumidor final',
    empresa: 'Empresa',
    restaurante_hotel: 'Restaurante u hotel',
    revendedor: 'Revendedor',
};

/** Días que faltan para el próximo cumpleaños (0 = hoy). null si no hay fecha. */
export const diasParaCumple = (fechaNacimiento) => {
    if (!fechaNacimiento) return null;
    const [, m, d] = String(fechaNacimiento).slice(0, 10).split('-').map(Number);
    const hoy = new Date();
    const inicioHoy = new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate());
    let proximo = new Date(hoy.getFullYear(), m - 1, d);
    if (proximo < inicioHoy) proximo = new Date(hoy.getFullYear() + 1, m - 1, d);
    return Math.round((proximo - inicioHoy) / 86400000);
};

/** '1990-05-14' -> '14/05' (el año de nacimiento no se muestra). */
export const formatoCumple = (fechaNacimiento) => {
    if (!fechaNacimiento) return '—';
    const [, m, d] = String(fechaNacimiento).slice(0, 10).split('-');
    return `${d}/${m}`;
};
export { descargarPdf } from './pdf';
