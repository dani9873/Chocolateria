// Exportación a PDF con el mismo diseño que el Excel: banda de título, tablas con encabezado de color,
// filas alternadas, formatos de moneda y fila de totales. Usa las mismas definiciones de hoja que descargarLibro.
// jsPDF se carga bajo demanda para no pesar en el resto de la aplicación.

const COLOR = {
    oscuro: [62, 33, 24],
    medio: [107, 62, 38],
    claro: [248, 239, 232],
    acento: [200, 146, 58],
    texto: [43, 26, 20],
    suave: [122, 100, 88],
};

const numero = (v, dec) => v.toLocaleString('es-GT', { minimumFractionDigits: dec, maximumFractionDigits: dec });

const FORMATOS = {
    moneda: (v) => `Q${numero(v, 2)}`,
    entero: (v) => numero(v, 0),
    numero: (v) => numero(v, 2),
    decimal3: (v) => numero(v, 3),
    porcentaje: (v) => `${numero(v, 2)}%`,
};

const esCelda = (v) => v !== null && typeof v === 'object' && 'valor' in v;

/** Las fuentes estándar del PDF solo traen caracteres latinos: los símbolos matemáticos se cambian por equivalentes. */
const limpiar = (texto) => String(texto)
    .replace(/Σ/g, 'Suma de').replace(/[−–]/g, '-').replace(/→/g, '->').replace(/≤/g, '<=').replace(/≥/g, '>=')
    .replace(/[“”]/g, '"').replace(/[‘’]/g, "'")
    .replace(/[\u2000-\u200b\u202f]/g, ' ')
    .replace(/[^\u0020-\u007e\u00a0-\u00ff\u2022\u2026\u20ac\n]/g, '');

const dar = (valor, formato) => {
    if (valor === null || valor === undefined || valor === '') return '';
    if (typeof valor === 'number' && FORMATOS[formato]) return FORMATOS[formato](valor);
    return limpiar(valor);
};

export const descargarPdf = async (hojas, archivo, { titulo, subtitulo } = {}) => {
    const { jsPDF } = await import('jspdf');
    const autoTable = (await import('jspdf-autotable')).default;

    const ancha = hojas.some((h) => h.columnas.length > 6);
    const doc = new jsPDF({ orientation: ancha ? 'landscape' : 'portrait', unit: 'pt', format: 'a4' });
    const W = doc.internal.pageSize.getWidth();
    const generado = new Date().toLocaleString('es-GT', { dateStyle: 'long', timeStyle: 'short' });

    const encabezado = (hoja) => {
        doc.setFillColor(...COLOR.oscuro);
        doc.rect(0, 0, W, 54, 'F');
        doc.setFillColor(...COLOR.acento);
        doc.rect(0, 54, W, 3, 'F');
        doc.setTextColor(255, 255, 255);
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(16);
        doc.text(limpiar(hoja.titulo), 36, 34);
        doc.setFont('helvetica', 'italic');
        doc.setFontSize(9);
        doc.setTextColor(...COLOR.suave);
        doc.text(limpiar(hoja.subtitulo ?? subtitulo ?? `Generado el ${generado}`), 36, 74);
    };

    hojas.forEach((hoja, i) => {
        // Las hojas siguientes continúan en la misma página si hay espacio; si no, abren una nueva.
        const H = doc.internal.pageSize.getHeight();
        const finalAnterior = i > 0 ? doc.lastAutoTable?.finalY ?? 0 : 0;
        let inicioY = 88;
        if (i === 0) {
            encabezado(hoja);
        } else if (finalAnterior + 150 < H - 40) {
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(12);
            doc.setTextColor(...COLOR.oscuro);
            doc.text(limpiar(hoja.titulo.replace(/^Chocolatería · /, '')), 36, finalAnterior + 34);
            inicioY = finalAnterior + 42;
        } else {
            doc.addPage();
            encabezado(hoja);
        }

        const cols = hoja.columnas;
        const agrupadas = cols.map((c) => !!c.agrupar);
        const cuerpo = [];
        hoja.filas.forEach((fila, r) => {
            const celdas = cols.map((col, c) => {
                const bruto = fila[col.clave];
                const celda = esCelda(bruto) ? bruto : { valor: bruto };
                const contenido = { content: dar(celda.valor, celda.formato ?? col.formato) };
                if (agrupadas[c]) {
                    if (r > 0 && hoja.filas[r - 1][col.clave] === bruto) return null;
                    let span = 1;
                    while (hoja.filas[r + span] && hoja.filas[r + span][col.clave] === bruto) span++;
                    contenido.rowSpan = span;
                    contenido.styles = { fontStyle: 'bold', fillColor: [234, 215, 198], valign: 'middle' };
                }
                return contenido;
            });
            cuerpo.push(celdas.filter((c) => c !== null));
        });

        const pie = cols.some((c) => c.total) && hoja.filas.length
            ? [cols.map((col, c) => {
                if (c === 0) return 'TOTAL';
                if (!col.total) return '';
                const suma = hoja.filas.reduce((s, f) => s + (Number(esCelda(f[col.clave]) ? f[col.clave].valor : f[col.clave]) || 0), 0);
                return dar(suma, col.formato);
            })]
            : undefined;

        autoTable(doc, {
            startY: inicioY,
            head: [cols.map((c) => limpiar(c.titulo))],
            body: cuerpo,
            foot: pie,
            margin: { left: 36, right: 36, top: 70, bottom: 40 },
            styles: { font: 'helvetica', fontSize: 8.5, textColor: COLOR.texto, cellPadding: 4, lineColor: [224, 205, 189], lineWidth: 0.4, overflow: 'linebreak' },
            headStyles: { fillColor: COLOR.medio, textColor: 255, fontStyle: 'bold', halign: 'center' },
            footStyles: { fillColor: COLOR.oscuro, textColor: 255, fontStyle: 'bold' },
            alternateRowStyles: { fillColor: COLOR.claro },
            columnStyles: Object.fromEntries(cols.map((c, idx) => {
                const numerica = ['moneda', 'entero', 'numero', 'decimal3', 'porcentaje'].includes(c.formato);
                return [idx, { halign: c.alinear ?? (numerica ? 'right' : 'left') }];
            })),
        });
    });

    // Pie de página con numeración.
    const paginas = doc.internal.getNumberOfPages();
    for (let p = 1; p <= paginas; p++) {
        doc.setPage(p);
        const H = doc.internal.pageSize.getHeight();
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8);
        doc.setTextColor(...COLOR.suave);
        doc.text('Chocolatería', 36, H - 18);
        doc.text(`Página ${p} de ${paginas}`, W - 36, H - 18, { align: 'right' });
    }

    doc.save(archivo);
};
