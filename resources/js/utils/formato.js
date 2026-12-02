import * as XLSX from 'xlsx';

const moneda = new Intl.NumberFormat('es-GT', { style: 'currency', currency: 'GTQ' });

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

export const exportarExcel = (filas, hoja, archivo) => {
    const worksheet = XLSX.utils.json_to_sheet(filas);
    const workbook = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(workbook, worksheet, hoja);
    XLSX.writeFile(workbook, archivo);
};
