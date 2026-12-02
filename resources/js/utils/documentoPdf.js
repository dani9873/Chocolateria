// PDF de una cotización, pedido por encargo o venta, listo para enviar al cliente:
// logo y datos del negocio, datos del cliente, detalle con descuentos, totales, condiciones y vigencia.
// jsPDF se carga bajo demanda para no pesar en el resto de la aplicación.

const COLOR = {
    oscuro: [62, 33, 24],
    medio: [107, 62, 38],
    claro: [248, 239, 232],
    acento: [200, 146, 58],
    texto: [43, 26, 20],
    suave: [122, 100, 88],
    borde: [224, 205, 189],
};

const DOCUMENTOS = {
    cotizacion: { titulo: 'COTIZACIÓN', prefijo: 'COT', archivo: 'Cotizacion' },
    encargo: { titulo: 'PEDIDO POR ENCARGO', prefijo: 'PED', archivo: 'Pedido' },
    venta: { titulo: 'COMPROBANTE DE VENTA', prefijo: 'VTA', archivo: 'Comprobante' },
};

const ENTREGAS = { tienda: 'En tienda', domicilio: 'A domicilio', recoger: 'Recoger en tienda' };
const TIPOS_CLIENTE = { consumidor_final: 'Consumidor final', empresa: 'Empresa', restaurante_hotel: 'Restaurante u hotel', revendedor: 'Revendedor' };

const num = (v, dec = 2) => (Number(v) || 0).toLocaleString('es-GT', { minimumFractionDigits: dec, maximumFractionDigits: dec });
const moneda = (v) => `Q${num(v)}`;
const redondear = (n) => Math.round(((Number(n) || 0) + Number.EPSILON) * 100) / 100;

/** '2026-12-17' -> '17 de diciembre de 2026' (sin conversión de zona horaria). */
const fechaLarga = (iso) => {
    if (!iso) return '';
    const [a, m, d] = String(iso).slice(0, 10).split('-').map(Number);
    return new Date(a, m - 1, d).toLocaleDateString('es-GT', { day: 'numeric', month: 'long', year: 'numeric' });
};

const cargarImagen = async (url) => {
    try {
        const blob = await (await fetch(url)).blob();
        return await new Promise((resolve) => {
            const lector = new FileReader();
            lector.onload = () => resolve(lector.result);
            lector.onerror = () => resolve(null);
            lector.readAsDataURL(blob);
        });
    } catch {
        return null;
    }
};

export const numeroDocumento = (venta) => {
    const def = DOCUMENTOS[venta.tipo] ?? DOCUMENTOS.venta;
    return `${def.prefijo}-${String(venta.id).padStart(4, '0')}`;
};

/**
 * @param {object} opciones
 * @param {object} opciones.venta    Venta con cliente, productos (con pivot), usuario, cupon, pagos.
 * @param {object} opciones.empresa  Datos del negocio (config/empresa.php).
 */
export const descargarDocumentoPdf = async ({ venta, empresa = {}, logoUrl = '/images/Chocolate_granola.png' }) => {
    const { jsPDF } = await import('jspdf');
    const autoTable = (await import('jspdf-autotable')).default;

    const def = DOCUMENTOS[venta.tipo] ?? DOCUMENTOS.venta;
    const esCotizacion = venta.tipo === 'cotizacion';
    const numero = numeroDocumento(venta);
    const logo = await cargarImagen(logoUrl);

    const doc = new jsPDF({ unit: 'pt', format: 'a4' });
    const W = doc.internal.pageSize.getWidth();
    const H = doc.internal.pageSize.getHeight();
    const M = 40;
    const ancho = W - M * 2;

    const color = (c) => doc.setTextColor(...c);
    const escribir = (texto, x, y, { tam = 10, estilo = 'normal', c = COLOR.texto, alinear = 'left', max } = {}) => {
        doc.setFont('helvetica', estilo);
        doc.setFontSize(tam);
        color(c);
        if (max) {
            const lineas = doc.splitTextToSize(String(texto), max);
            doc.text(lineas, x, y, { align: alinear });
            return lineas.length;
        }
        doc.text(String(texto), x, y, { align: alinear });
        return 1;
    };
    const rellenar = (c) => doc.setFillColor(...c);
    const linea = (y, c = COLOR.borde, grosor = 0.6) => { doc.setDrawColor(...c); doc.setLineWidth(grosor); doc.line(M, y, W - M, y); };

    // ------------------------------------------------------------ Encabezado: logo y datos del negocio
    if (logo) doc.addImage(logo, 'PNG', M - 6, 22, 96, 96);
    const xEmpresa = W - M;
    escribir(empresa.nombre ?? 'Chocolatería', xEmpresa, 52, { tam: 20, estilo: 'bold', c: COLOR.oscuro, alinear: 'right' });
    if (empresa.lema) escribir(empresa.lema, xEmpresa, 68, { tam: 10, estilo: 'italic', c: COLOR.acento, alinear: 'right' });
    const contacto = [
        empresa.nit && `NIT: ${empresa.nit}`,
        empresa.direccion,
        [empresa.telefono && `Tel. ${empresa.telefono}`, empresa.whatsapp && `WhatsApp ${empresa.whatsapp}`].filter(Boolean).join('  ·  '),
        empresa.email,
        empresa.sitio_web,
    ].filter(Boolean);
    contacto.forEach((l, i) => escribir(l, xEmpresa, 86 + i * 12, { tam: 8.5, c: COLOR.suave, alinear: 'right' }));

    rellenar(COLOR.acento);
    doc.rect(M, 128, ancho, 2.5, 'F');

    // ------------------------------------------------------------ Título y recuadro de número y fechas
    escribir(def.titulo, M, 166, { tam: 24, estilo: 'bold', c: COLOR.oscuro });
    escribir(esCotizacion ? 'Propuesta de precios' : 'Detalle del documento', M, 182, { tam: 10, estilo: 'italic', c: COLOR.suave });

    const filasCaja = [
        ['No.', numero],
        ['Fecha', fechaLarga(venta.fecha)],
        ...(esCotizacion && venta.valida_hasta ? [['Válida hasta', fechaLarga(venta.valida_hasta)]] : []),
        ...(venta.tipo === 'encargo' && venta.fecha_entrega ? [['Entrega', fechaLarga(venta.fecha_entrega)]] : []),
    ];
    const cajaW = 215;
    const cajaH = 14 + filasCaja.length * 15;
    rellenar(COLOR.claro);
    doc.setDrawColor(...COLOR.borde);
    doc.roundedRect(W - M - cajaW, 142, cajaW, cajaH, 4, 4, 'FD');
    filasCaja.forEach(([etiqueta, valor], i) => {
        const y = 158 + i * 15;
        const resaltar = etiqueta === 'Válida hasta';
        escribir(etiqueta, W - M - cajaW + 12, y, { tam: 9, c: COLOR.suave });
        escribir(valor, W - M - 12, y, { tam: 9.5, estilo: 'bold', c: resaltar ? COLOR.medio : COLOR.texto, alinear: 'right' });
    });

    // ------------------------------------------------------------ Cliente y condiciones de entrega y pago
    const yCajas = Math.max(142 + cajaH, 192) + 18;
    const mitad = (ancho - 14) / 2;
    const cliente = venta.cliente ?? {};
    const credito = venta.forma_pago === 'credito';

    const izquierda = [
        ['Cliente', cliente.nombre ?? '—', true],
        cliente.tipo_cliente && ['Tipo', TIPOS_CLIENTE[cliente.tipo_cliente] ?? cliente.tipo_cliente],
        cliente.telefono && ['Teléfono', cliente.telefono],
        cliente.email && ['Correo', cliente.email],
    ].filter(Boolean);
    const derecha = [
        ['Entrega', ENTREGAS[venta.tipo_entrega] ?? 'En tienda'],
        venta.tipo_entrega !== 'tienda' && venta.fecha_entrega && ['Fecha de entrega', fechaLarga(venta.fecha_entrega)],
        venta.direccion_entrega && ['Dirección', venta.direccion_entrega],
        ['Forma de pago', credito ? `Crédito${venta.fecha_vencimiento ? ` (vence el ${fechaLarga(venta.fecha_vencimiento)})` : ''}` : 'Contado'],
        venta.usuario?.name && ['Atendido por', venta.usuario.name],
    ].filter(Boolean);

    const dibujarCaja = (x, titulo, filas, col = 72) => {
        let y = yCajas + 30;
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        const medidas = filas.map(([, v]) => doc.splitTextToSize(String(v), mitad - col - 12).length);
        const alto = 34 + medidas.reduce((s, n) => s + n * 13, 0) + 8;
        rellenar(COLOR.claro);
        doc.setDrawColor(...COLOR.borde);
        doc.roundedRect(x, yCajas, mitad, alto, 4, 4, 'FD');
        escribir(titulo.toUpperCase(), x + 12, yCajas + 17, { tam: 8, estilo: 'bold', c: COLOR.medio });
        filas.forEach(([etiqueta, valor, grande], i) => {
            escribir(etiqueta, x + 12, y, { tam: 8.5, c: COLOR.suave });
            const n = escribir(valor, x + col, y, { tam: grande ? 10.5 : 9, estilo: grande ? 'bold' : 'normal', max: mitad - col - 12 });
            y += n * 13;
        });
        return alto;
    };
    const alto1 = dibujarCaja(M, 'Preparado para', izquierda);
    const alto2 = dibujarCaja(M + mitad + 14, 'Entrega y pago', derecha, 92);
    const yTabla = yCajas + Math.max(alto1, alto2) + 20;

    // ------------------------------------------------------------ Detalle
    const lineas = (venta.productos ?? []).map((p, i) => {
        const precio = Number(p.pivot?.precio_unitario ?? p.precio);
        const cantidad = Number(p.pivot?.cantidad);
        const descuento = Number(p.pivot?.descuento_porcentaje) || 0;
        return [i + 1, p.nombre, cantidad, moneda(precio), descuento > 0 ? `${num(descuento, 0)}%` : '—', moneda(redondear(precio * cantidad * (1 - descuento / 100)))];
    });

    autoTable(doc, {
        startY: yTabla,
        head: [['#', 'Producto', 'Cant.', 'Precio unitario', 'Desc.', 'Subtotal']],
        body: lineas,
        margin: { left: M, right: M, top: 40, bottom: 70 },
        styles: { font: 'helvetica', fontSize: 9.5, textColor: COLOR.texto, cellPadding: { top: 6, bottom: 6, left: 6, right: 6 }, lineColor: COLOR.borde, lineWidth: 0.4 },
        headStyles: { fillColor: COLOR.medio, textColor: 255, fontStyle: 'bold', halign: 'center' },
        alternateRowStyles: { fillColor: COLOR.claro },
        columnStyles: {
            0: { halign: 'center', cellWidth: 26 },
            1: { halign: 'left' },
            2: { halign: 'center', cellWidth: 44 },
            3: { halign: 'right', cellWidth: 82 },
            4: { halign: 'center', cellWidth: 44 },
            5: { halign: 'right', cellWidth: 82, fontStyle: 'bold' },
        },
    });

    // ------------------------------------------------------------ Totales y observaciones
    const subtotal = Number(venta.subtotal) || 0;
    const filasTotales = [
        ['Subtotal', moneda(subtotal)],
        Number(venta.descuento_monto) > 0 && [`Descuento${venta.descuento_tipo === 'porcentaje' ? ` (${num(venta.descuento_valor, 0)}%)` : ''}`, `-${moneda(venta.descuento_monto)}`, 'verde'],
        Number(venta.descuento_cupon) > 0 && [`Cupón ${venta.cupon?.codigo ?? ''}`.trim(), `-${moneda(venta.descuento_cupon)}`, 'verde'],
        Number(venta.costo_envio) > 0 && ['Envío a domicilio', moneda(venta.costo_envio)],
    ].filter(Boolean);

    const alturaTotales = filasTotales.length * 16 + 40 + (!esCotizacion ? 32 : 0);
    let y = doc.lastAutoTable.finalY + 18;
    if (y + alturaTotales > H - 80) {
        doc.addPage();
        y = 60;
    }
    const xT = W - M - 230;
    filasTotales.forEach(([etiqueta, valor, tono], i) => {
        escribir(etiqueta, xT + 10, y + 12 + i * 16, { tam: 9.5, c: COLOR.suave });
        escribir(valor, W - M - 10, y + 12 + i * 16, { tam: 9.5, c: tono === 'verde' ? [40, 120, 70] : COLOR.texto, alinear: 'right' });
    });
    let yTotal = y + filasTotales.length * 16 + 6;
    rellenar(COLOR.oscuro);
    doc.roundedRect(xT, yTotal, 230, 30, 4, 4, 'F');
    escribir('TOTAL', xT + 12, yTotal + 20, { tam: 11, estilo: 'bold', c: [255, 255, 255] });
    escribir(moneda(venta.total), W - M - 12, yTotal + 21, { tam: 14, estilo: 'bold', c: [255, 255, 255], alinear: 'right' });

    if (!esCotizacion) {
        const pagado = Number(venta.pagado) || 0;
        const saldo = Math.max(0, redondear((Number(venta.total) || 0) - pagado));
        escribir('Pagado', xT + 10, yTotal + 48, { tam: 9.5, c: COLOR.suave });
        escribir(moneda(pagado), W - M - 10, yTotal + 48, { tam: 9.5, alinear: 'right' });
        escribir('Saldo pendiente', xT + 10, yTotal + 63, { tam: 9.5, estilo: 'bold', c: saldo > 0 ? [170, 40, 40] : [40, 120, 70] });
        escribir(moneda(saldo), W - M - 10, yTotal + 63, { tam: 9.5, estilo: 'bold', c: saldo > 0 ? [170, 40, 40] : [40, 120, 70], alinear: 'right' });
        yTotal += 34;
    }

    // Observaciones a la izquierda de los totales.
    if (venta.notas) {
        const anchoNotas = ancho - 230 - 20;
        escribir('OBSERVACIONES', M, y + 12, { tam: 8, estilo: 'bold', c: COLOR.medio });
        escribir(venta.notas, M, y + 27, { tam: 9, c: COLOR.texto, max: anchoNotas });
    }

    // ------------------------------------------------------------ Condiciones y llamado a la acción
    y = yTotal + 52;
    const condiciones = [
        esCotizacion && venta.valida_hasta && `Esta cotización es válida hasta el ${fechaLarga(venta.valida_hasta)}. Después de esa fecha, los precios y la disponibilidad pueden variar.`,
        ...(empresa.condiciones ?? []),
    ].filter(Boolean);

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8.5);
    const medidasCondiciones = condiciones.map((c) => doc.splitTextToSize(`•  ${c}`, ancho - 8).length * 11.5);
    const alturaBloque = 26 + medidasCondiciones.reduce((s, n) => s + n, 0) + (esCotizacion ? 70 : 20);
    if (y + alturaBloque > H - 60) {
        doc.addPage();
        y = 60;
    }

    linea(y - 14);
    escribir('CONDICIONES', M, y, { tam: 8, estilo: 'bold', c: COLOR.medio });
    let yc = y + 15;
    condiciones.forEach((c, i) => {
        escribir(`•  ${c}`, M + 2, yc, { tam: 8.5, c: COLOR.suave, max: ancho - 8 });
        yc += medidasCondiciones[i];
    });

    if (esCotizacion) {
        const contactoAceptar = [empresa.whatsapp && `WhatsApp ${empresa.whatsapp}`, empresa.telefono && `Tel. ${empresa.telefono}`, empresa.email].filter(Boolean).join('  ·  ');
        yc += 8;
        const textoAceptar = contactoAceptar ? `Responda a este mensaje o comuníquese con nosotros: ${contactoAceptar}` : 'Responda a este mensaje o comuníquese con nosotros para confirmar su pedido.';
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8.5);
        const lineasAceptar = doc.splitTextToSize(textoAceptar, ancho - 28).length;
        const altoAceptar = 30 + lineasAceptar * 11.5;
        rellenar([252, 246, 236]);
        doc.setDrawColor(...COLOR.acento);
        doc.setLineWidth(0.8);
        doc.roundedRect(M, yc, ancho, altoAceptar, 4, 4, 'FD');
        escribir('¿Desea aceptar esta cotización?', M + 14, yc + 17, { tam: 10, estilo: 'bold', c: COLOR.oscuro });
        escribir(textoAceptar, M + 14, yc + 31, { tam: 8.5, c: COLOR.suave, max: ancho - 28 });
        yc += altoAceptar;
    }
    escribir(empresa.mensaje_final ?? '¡Gracias por su preferencia!', W / 2, yc + 26, { tam: 11, estilo: 'italic', c: COLOR.medio, alinear: 'center' });

    // ------------------------------------------------------------ Pie de página
    const paginas = doc.internal.getNumberOfPages();
    for (let p = 1; p <= paginas; p++) {
        doc.setPage(p);
        linea(H - 44, COLOR.borde);
        const pie = [empresa.nombre, empresa.telefono, empresa.email].filter(Boolean).join('  ·  ');
        escribir(pie, M, H - 28, { tam: 8, c: COLOR.suave });
        escribir(`${numero}  ·  Página ${p} de ${paginas}`, W - M, H - 28, { tam: 8, c: COLOR.suave, alinear: 'right' });
    }

    const nombreCliente = (cliente.nombre ?? 'cliente').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^A-Za-z0-9]+/g, '_').replace(/^_|_$/g, '');
    doc.save(`${def.archivo}_${numero}_${nombreCliente}.pdf`);
};
