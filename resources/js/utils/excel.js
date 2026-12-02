// Exportación a Excel con diseño: título, encabezados de color, filas alternadas,
// formatos de moneda/número, filtros, fila congelada y totales con fórmulas.
// ExcelJS se carga bajo demanda para no pesar en el resto de la aplicación.

const COLOR = {
    oscuro: 'FF3E2118',   // chocolate oscuro (título)
    medio: 'FF6B3E26',    // encabezados
    claro: 'FFF8EFE8',    // filas alternadas
    acento: 'FFC8923A',   // línea dorada
    seccion: 'FFEAD7C6',  // celdas de sección/agrupadas
    borde: 'FFE0CDBD',
    texto: 'FF2B1A14',
    suave: 'FF7A6458',
};

const FORMATOS = {
    moneda: '"Q"#,##0.00',
    entero: '#,##0',
    numero: '#,##0.00',
    decimal3: '#,##0.000',
    porcentaje: '0.00"%"',
    texto: '@',
};

const fino = { style: 'thin', color: { argb: COLOR.borde } };
const bordes = { top: fino, left: fino, bottom: fino, right: fino };

const letra = (n) => {
    let s = '';
    while (n > 0) { const r = (n - 1) % 26; s = String.fromCharCode(65 + r) + s; n = Math.floor((n - 1) / 26); }
    return s;
};

const esCelda = (v) => v !== null && typeof v === 'object' && 'valor' in v;

/**
 * hoja: {
 *   nombre, titulo, subtitulo?,
 *   columnas: [{ clave, titulo, formato?: 'moneda'|'entero'|'numero'|'decimal3'|'porcentaje'|'texto',
 *                ancho?, alinear?, total?: boolean, agrupar?: boolean }],
 *   filas: [{ [clave]: valor | { valor, formato } }]
 * }
 */
const agregarHoja = (libro, hoja) => {
    const ws = libro.addWorksheet(hoja.nombre.slice(0, 31), {
        views: [{ showGridLines: false }],
        pageSetup: { orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 },
    });
    const cols = hoja.columnas;
    const n = cols.length;
    const ultima = letra(n);

    // Título
    ws.mergeCells(`A1:${ultima}1`);
    const t = ws.getCell('A1');
    t.value = hoja.titulo;
    t.font = { name: 'Calibri', size: 18, bold: true, color: { argb: 'FFFFFFFF' } };
    t.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR.oscuro } };
    t.alignment = { vertical: 'middle', horizontal: 'left', indent: 1 };
    ws.getRow(1).height = 34;

    // Subtítulo
    ws.mergeCells(`A2:${ultima}2`);
    const s = ws.getCell('A2');
    s.value = hoja.subtitulo ?? '';
    s.font = { name: 'Calibri', size: 10, italic: true, color: { argb: COLOR.suave } };
    s.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR.claro } };
    s.alignment = { vertical: 'middle', horizontal: 'left', indent: 1 };
    ws.getRow(2).height = 20;

    // Línea dorada
    for (let c = 1; c <= n; c++) {
        ws.getCell(3, c).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR.acento } };
    }
    ws.getRow(3).height = 4;

    // Encabezados
    const filaEnc = 4;
    cols.forEach((col, i) => {
        const c = ws.getCell(filaEnc, i + 1);
        c.value = col.titulo;
        c.font = { name: 'Calibri', size: 11, bold: true, color: { argb: 'FFFFFFFF' } };
        c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR.medio } };
        c.alignment = { vertical: 'middle', horizontal: 'center', wrapText: true };
        c.border = bordes;
    });
    ws.getRow(filaEnc).height = 26;

    // Datos
    const primera = filaEnc + 1;
    hoja.filas.forEach((fila, r) => {
        const rowNum = primera + r;
        const row = ws.getRow(rowNum);
        cols.forEach((col, i) => {
            const bruto = fila[col.clave];
            const celda = esCelda(bruto) ? bruto : { valor: bruto };
            const formato = celda.formato ?? col.formato;
            const c = row.getCell(i + 1);
            c.value = celda.valor === undefined || celda.valor === null || celda.valor === '' ? (formato && formato !== 'texto' ? null : '') : celda.valor;
            c.font = { name: 'Calibri', size: 11, color: { argb: COLOR.texto } };
            c.border = bordes;
            if (r % 2 === 1) c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR.claro } };
            if (formato && FORMATOS[formato] && typeof c.value === 'number') c.numFmt = FORMATOS[formato];
            const numerica = typeof c.value === 'number';
            c.alignment = {
                vertical: 'middle',
                horizontal: col.alinear ?? (numerica ? 'right' : 'left'),
                wrapText: !numerica,
                indent: numerica ? 0 : 1,
            };
        });
        row.height = Math.max(20, ...cols.map((col) => {
            const v = fila[col.clave];
            const texto = String(esCelda(v) ? v.valor : v ?? '');
            const ancho = col.ancho ?? 18;
            return Math.ceil(texto.length / Math.max(ancho - 2, 6)) * 16 + 4;
        }));
    });

    // Celdas agrupadas (misma categoría en filas seguidas se combinan)
    cols.forEach((col, i) => {
        if (!col.agrupar) return;
        let inicio = 0;
        for (let r = 1; r <= hoja.filas.length; r++) {
            if (r === hoja.filas.length || hoja.filas[r][col.clave] !== hoja.filas[inicio][col.clave]) {
                if (r - 1 > inicio) ws.mergeCells(primera + inicio, i + 1, primera + r - 1, i + 1);
                const c = ws.getCell(primera + inicio, i + 1);
                c.font = { name: 'Calibri', size: 11, bold: true, color: { argb: COLOR.oscuro } };
                c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR.seccion } };
                c.alignment = { vertical: 'middle', horizontal: 'left', indent: 1, wrapText: true };
                inicio = r;
            }
        }
    });

    const ultimaDatos = primera + hoja.filas.length - 1;

    // Totales con fórmula
    const conTotal = cols.some((c) => c.total);
    if (conTotal && hoja.filas.length) {
        const rt = ultimaDatos + 1;
        cols.forEach((col, i) => {
            const c = ws.getCell(rt, i + 1);
            c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: COLOR.oscuro } };
            c.font = { name: 'Calibri', size: 11, bold: true, color: { argb: 'FFFFFFFF' } };
            c.border = bordes;
            c.alignment = { vertical: 'middle', horizontal: col.total ? 'right' : 'left', indent: col.total ? 0 : 1 };
            if (i === 0) c.value = 'TOTAL';
            if (col.total) {
                const L = letra(i + 1);
                c.value = { formula: `SUM(${L}${primera}:${L}${ultimaDatos})` };
                if (FORMATOS[col.formato]) c.numFmt = FORMATOS[col.formato];
            }
        });
        ws.getRow(rt).height = 24;
    }

    // Anchos
    cols.forEach((col, i) => {
        const maxTexto = Math.max(
            col.titulo.length,
            ...hoja.filas.map((f) => {
                const v = f[col.clave];
                return String(esCelda(v) ? v.valor : v ?? '').length;
            })
        );
        ws.getColumn(i + 1).width = col.ancho ?? Math.min(Math.max(maxTexto + 4, 12), 42);
    });

    if (!hoja.sinFiltro && hoja.filas.length) {
        ws.autoFilter = { from: { row: filaEnc, column: 1 }, to: { row: ultimaDatos, column: n } };
    }
    ws.views = [{ state: 'frozen', ySplit: filaEnc, showGridLines: false }];
    return ws;
};

const marcaDeTiempo = () =>
    new Date().toLocaleString('es-GT', { dateStyle: 'long', timeStyle: 'short' });

/** Crea el libro con una o varias hojas y lo descarga. */
export const descargarLibro = async (hojas, archivo) => {
    const ExcelJS = (await import('exceljs')).default;
    const libro = new ExcelJS.Workbook();
    libro.creator = 'Chocolatería';
    libro.created = new Date();
    hojas.forEach((h) => agregarHoja(libro, { subtitulo: `Generado el ${marcaDeTiempo()}`, ...h }));

    const buffer = await libro.xlsx.writeBuffer();
    const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = archivo;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
};

export { marcaDeTiempo };
