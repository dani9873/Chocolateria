// Contenido del glosario. Cada término se explica en lenguaje sencillo; cuando es un cálculo se muestra la fórmula
// y un ejemplo con números. `ruta` es el nombre de la ruta de la pantalla donde se ve ese concepto.

export const SECCIONES = [
    // ------------------------------------------------------------------------------------------------ Visión general
    {
        id: 'general',
        titulo: 'Cómo funciona el sistema',
        icono: '🧭',
        ruta: 'dashboard',
        resumen: 'Una vista de conjunto: qué pasa desde que compras la materia prima hasta que cobras la venta.',
        terminos: [
            {
                id: 'ciclo-del-negocio',
                termino: 'El ciclo del negocio',
                definicion: 'Todo el sistema sigue el recorrido natural de una chocolatería. Cada pantalla es un paso de ese recorrido y alimenta a la siguiente.',
                puntos: [
                    '1. Compras y Órdenes de compra: pides y recibes materia prima (cacao, azúcar, cajas...). Al recibirla, sube el inventario de materias primas.',
                    '2. Materias primas: es lo que tienes en bodega para fabricar.',
                    '3. Producción: conviertes materia prima en producto terminado. Baja la materia prima y suben las existencias del producto, con su lote y vencimiento.',
                    '4. Productos: lo que vendes, con su receta, costo y precio.',
                    '5. Ventas (y Cotizaciones): vendes a tus clientes. Baja el inventario del producto.',
                    '6. Cobros: registras los pagos y abonos. Si el cliente te debe, queda como «por cobrar».',
                    '7. Gastos, Metas, Reportes y Dashboard: mides cuánto ganas realmente y si vas cumpliendo tus metas.',
                ],
            },
            {
                id: 'moneda',
                termino: 'Quetzal (Q)',
                definicion: 'Todos los montos del sistema están en quetzales. Los precios, costos, gastos y totales se muestran con el símbolo Q y dos decimales.',
            },
            {
                id: 'sin-datos',
                termino: '«Sin datos»',
                definicion: 'Aparece cuando un indicador no se puede calcular todavía. No significa cero: significa que falta información para calcularlo.',
                ejemplo: 'El crecimiento de ventas muestra «Sin datos» si el período anterior no tuvo ventas, porque no se puede comparar contra nada. Mostrar «100 %» o «0 %» sería engañoso.',
            },
            {
                id: 'venta-valida',
                termino: 'Venta válida',
                definicion: 'Es la venta que sí cuenta como ingreso real. Se excluyen las ventas Canceladas, las Reembolsadas y las Cotizaciones.',
                puntos: [
                    'Todos los totales del dashboard y de los reportes usan solamente ventas válidas.',
                    'Una venta Cancelada o Reembolsada sigue guardada como historial, pero no suma dinero ni descuenta inventario.',
                ],
            },
            {
                id: 'inventario-existencias',
                termino: 'Inventario, existencias o stock',
                definicion: 'Son las unidades (o kilos, litros...) que tienes disponibles ahora mismo. Hay dos inventarios: el de productos terminados y el de materias primas.',
            },
            {
                id: 'zona-horaria',
                termino: 'Fechas y hora',
                definicion: 'Las fechas se muestran como día/mes/año y el sistema usa la hora de Guatemala. Las ventas, pagos, gastos y producciones no pueden tener fecha futura; solo las entregas y los vencimientos pueden ser posteriores.',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Dashboard
    {
        id: 'dashboard',
        titulo: 'Dashboard (indicadores)',
        icono: '📊',
        ruta: 'dashboard',
        resumen: 'La pantalla de inicio. Resume cómo va el negocio en el período que elijas.',
        terminos: [
            {
                id: 'periodo',
                termino: 'Período',
                definicion: 'El rango de fechas que analiza el dashboard.',
                puntos: [
                    'Hoy: solo el día de hoy.',
                    'Últimos 7 días: hoy y los 6 días anteriores.',
                    'Este mes: desde el día 1 del mes hasta hoy.',
                    'Este año: desde el 1 de enero hasta hoy.',
                    'Personalizado: tú eliges la fecha de inicio y la de fin.',
                ],
            },
            {
                id: 'periodo-anterior',
                termino: 'Período anterior (de comparación)',
                definicion: 'Para saber si vas mejor o peor, el sistema compara contra un período equivalente anterior.',
                puntos: [
                    '«Este mes» se compara contra el mismo tramo del mes anterior (del 1 al 15 de diciembre contra del 1 al 15 de noviembre).',
                    '«Este año» se compara contra el mismo tramo del año anterior.',
                    'Los demás períodos se comparan contra los días inmediatamente anteriores, de la misma duración.',
                ],
            },
            {
                id: 'ventas-totales',
                termino: 'Ventas totales',
                definicion: 'El dinero total de las ventas válidas del período, incluyendo el costo de envío cobrado y ya con descuentos y cupones aplicados.',
                formula: 'Suma del total de cada venta válida del período',
            },
            {
                id: 'numero-de-ventas',
                termino: 'Número de ventas',
                definicion: 'Cuántas ventas válidas se hicieron en el período (no cuenta cotizaciones, canceladas ni reembolsadas).',
            },
            {
                id: 'ticket-promedio',
                termino: 'Ticket promedio',
                definicion: 'Cuánto gasta, en promedio, un cliente en cada compra. Si sube, tus clientes compran más por vez.',
                formula: 'Ventas totales ÷ Número de ventas',
                ejemplo: 'Q10,000 vendidos en 40 ventas → ticket promedio de Q250.',
            },
            {
                id: 'crecimiento',
                termino: 'Crecimiento',
                definicion: 'Cuánto subieron o bajaron las ventas comparadas con el período anterior, en porcentaje.',
                formula: '(Ventas de este período − Ventas del período anterior) ÷ Ventas del período anterior × 100',
                ejemplo: 'Vendiste Q11,600 y en el período anterior Q10,000 → crecimiento de +16 %.',
                ojo: 'Muestra «Sin datos» si el período anterior no tuvo ventas.',
            },
            {
                id: 'productos-mas-vendidos',
                termino: 'Productos más vendidos',
                definicion: 'Los 5 productos con más unidades vendidas en el período, con las unidades y el dinero que dejaron.',
            },
            {
                id: 'estados-de-ventas',
                termino: 'Estados de ventas (gráfico)',
                definicion: 'Cuántas ventas hay en cada estado (Pendiente, Procesando, Completada, Cancelada, Reembolsada) dentro del período. Ayuda a ver cuántas ventas se están quedando sin completar o cancelándose.',
            },
            {
                id: 'clientes-activos',
                termino: 'Clientes activos',
                definicion: 'Clientes que hicieron al menos una compra válida en el período.',
            },
            {
                id: 'clientes-inactivos',
                termino: 'Clientes inactivos',
                definicion: 'Clientes registrados que no compraron en el período.',
                formula: 'Clientes registrados − Clientes activos',
            },
            {
                id: 'clientes-nuevos',
                termino: 'Clientes nuevos',
                definicion: 'Clientes que se registraron en el sistema durante el período.',
            },
            {
                id: 'frecuencia-de-compra',
                termino: 'Frecuencia de compra',
                definicion: 'Cada cuántos días, en promedio, compra un cliente activo.',
                formula: 'Días del período ÷ (Número de ventas ÷ Clientes activos)',
                ejemplo: 'En 30 días hubo 60 ventas de 20 clientes activos: cada cliente compró 3 veces → compra cada 10 días.',
            },
            {
                id: 'retencion',
                termino: 'Retención de clientes',
                definicion: 'De los clientes que ya te habían comprado antes del período, qué porcentaje volvió a comprar en el período. Mide la fidelidad.',
                formula: 'Clientes que ya habían comprado y volvieron ÷ Clientes que ya habían comprado × 100',
                ejemplo: 'Antes del mes habían comprado 20 clientes y 14 volvieron este mes → retención de 70 %.',
                ojo: 'Muestra «Sin datos» si todavía no había clientes que hubieran comprado antes.',
            },
            {
                id: 'valor-del-inventario',
                termino: 'Valor del inventario (a costo)',
                definicion: 'Cuánto dinero tienes «guardado» en inventario, valorado a lo que te costó (no a lo que lo venderías). Incluye productos terminados y materias primas.',
                formula: 'Suma de (existencias de cada producto × costo real del producto) + Suma de (cantidad de cada materia prima × su costo unitario)',
                ejemplo: '20 barras que cuestan Q10 cada una (Q200) + 5 kg de cacao a Q60 (Q300) → Q500 de valor de inventario.',
            },
            {
                id: 'rotacion',
                termino: 'Rotación de inventario',
                definicion: 'Cuántas veces «se vendió» el inventario en el período. Entre más alta, más rápido se mueve lo que produces y compras; muy baja significa dinero parado.',
                formula: 'Costo de lo vendido en el período ÷ Valor del inventario',
                ejemplo: 'Vendiste productos que te costaron Q4,000 y tienes Q2,000 en inventario → rotación de 2 veces.',
            },
            {
                id: 'dias-de-inventario',
                termino: 'Días de inventario restante',
                definicion: 'Cuántos días te alcanzan los productos que tienes si sigues vendiendo al ritmo de los últimos 30 días.',
                formula: 'Unidades de producto en existencia ÷ (Unidades vendidas en los últimos 30 días ÷ 30)',
                ejemplo: 'Tienes 300 unidades y vendiste 600 en 30 días (20 por día) → te alcanzan 15 días.',
                ojo: 'Muestra «Sin datos» si no hubo ventas en los últimos 30 días.',
            },
            {
                id: 'alertas-stock-bajo',
                termino: 'Alertas de stock bajo',
                definicion: 'Cuántos productos y materias primas están en su «stock mínimo» o por debajo. Es una señal para producir o comprar.',
                puntos: ['Un producto o materia prima entra en alerta cuando sus existencias son iguales o menores que el stock mínimo que definiste.', 'Las materias primas con stock mínimo 0 no generan alerta.'],
            },
            {
                id: 'lotes-por-vencer',
                termino: 'Lotes por vencer',
                definicion: 'Lotes de producto o de materia prima que ya están vencidos o que vencen en los próximos 14 días y todavía tienen existencias.',
            },
            {
                id: 'ingresos-brutos',
                termino: 'Ingresos brutos',
                definicion: 'Lo mismo que las ventas totales: todo el dinero vendido antes de restar cualquier costo.',
            },
            {
                id: 'costo-materia-prima',
                termino: 'Costo de materia prima',
                definicion: 'Lo que costó la materia prima de todo lo que vendiste, según la receta de cada producto. Es el costo de los ingredientes, no lo que compraste ese mes.',
                formula: 'Suma de (unidades vendidas × costo de materia prima por unidad, según la receta)',
                ojo: 'Usa el costo que tenía la receta el día de la venta; si después sube el cacao, las ventas pasadas no cambian.',
            },
            {
                id: 'ingresos-netos',
                termino: 'Ingresos netos',
                definicion: 'Lo que queda de las ventas después de pagar los ingredientes de lo vendido. Todavía no descuenta mano de obra ni gastos.',
                formula: 'Ingresos brutos − Costo de materia prima',
            },
            {
                id: 'margen-de-ganancia',
                termino: 'Margen de ganancia (margen bruto)',
                definicion: 'Del total vendido, qué porcentaje queda después de pagar los ingredientes.',
                formula: 'Ingresos netos ÷ Ingresos brutos × 100',
                ejemplo: 'Vendes Q1,000 y los ingredientes costaron Q350 → ingresos netos Q650 y margen de 65 %.',
            },
            {
                id: 'gastos-en-materia-prima',
                termino: 'Gastos en materia prima',
                definicion: 'Cuánto dinero compraste de materia prima en el período (módulo Compras, sin contar los ajustes). Es dinero que salió de caja, aunque aún no se haya vendido producto hecho con esa materia prima.',
                ojo: 'No es lo mismo que el «costo de materia prima»: este es lo que compraste; aquel es lo que gastaste en lo que ya vendiste.',
            },
            {
                id: 'gastos-de-operacion',
                termino: 'Gastos de operación',
                definicion: 'Los gastos para mantener el negocio funcionando: alquiler, luz, sueldos, transporte, publicidad... Se registran en el módulo Gastos de operación.',
            },
            {
                id: 'utilidad-operativa',
                termino: 'Utilidad operativa',
                definicion: 'Lo que realmente ganó el negocio en el período, después de pagar ingredientes, mano de obra por unidad y los gastos de operación.',
                formula: 'Ingresos brutos − Costo de materia prima − Mano de obra y gastos por unidad vendida − Gastos de operación',
                ejemplo: 'Ventas Q10,000 − ingredientes Q3,500 − mano de obra Q300 − gastos Q4,300 = utilidad de Q1,900.',
                ojo: 'Puede ser negativa (pérdida). En la primera semana del mes suele salir negativa porque el alquiler se paga el día 1 y las ventas aún no se acumulan.',
            },
            {
                id: 'margen-operativo',
                termino: 'Margen operativo',
                definicion: 'Qué porcentaje de las ventas se convierte en utilidad real.',
                formula: 'Utilidad operativa ÷ Ingresos brutos × 100',
            },
            {
                id: 'cuentas-por-cobrar',
                termino: 'Cuentas por cobrar',
                definicion: 'El dinero que tus clientes todavía te deben por ventas válidas (crédito, abonos pendientes o ventas aún sin pagar). Se calcula a la fecha de hoy, no por período.',
                formula: 'Suma de (total de la venta − pagos recibidos) de las ventas válidas con saldo',
            },
            {
                id: 'saldo-vencido',
                termino: 'Saldo vencido',
                definicion: 'La parte de las cuentas por cobrar cuya fecha de vencimiento ya pasó. Es el dinero que deberías ir a cobrar primero.',
            },
            {
                id: 'meta-del-mes',
                termino: 'Meta del mes: avance y proyección',
                definicion: 'Compara las ventas del mes actual contra la meta que definiste en Metas mensuales.',
                formula: 'Avance = Ventas del mes ÷ Meta × 100.   Proyección = Ventas hasta hoy ÷ días transcurridos × días del mes',
                ejemplo: 'Meta Q11,000. Al día 10 llevas Q4,000 → avance 36 %; al ritmo actual cerrarías el mes en Q4,000 ÷ 10 × 31 = Q12,400, o sea, cumplirías la meta.',
                ojo: 'Si no hay meta definida para el mes, el dashboard te invita a definirla.',
            },
            {
                id: 'tiempo-de-procesamiento',
                termino: 'Tiempo de procesamiento de ventas',
                definicion: 'Cuántas horas pasan, en promedio, desde que registras una venta hasta que la marcas como Completada. Mide qué tan rápido despachas.',
            },
            {
                id: 'tiempo-de-reposicion',
                termino: 'Tiempo de reposición',
                definicion: 'Cada cuántos días, en promedio, vuelves a comprar la misma materia prima. Ayuda a planear cuándo pedir.',
            },
            {
                id: 'ventas-por-usuario',
                termino: 'Ventas por usuario',
                definicion: 'Cuántas ventas registró en promedio cada persona del equipo que vendió en el período.',
                formula: 'Número de ventas ÷ Usuarios que registraron ventas',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Ventas
    {
        id: 'ventas',
        titulo: 'Ventas, cotizaciones y cobros',
        icono: '🧾',
        ruta: 'ventas.index',
        resumen: 'Todo lo relacionado con vender: tipos de documento, estados, descuentos, entregas, créditos y abonos.',
        terminos: [
            {
                id: 'tipos-de-venta',
                termino: 'Tipos de documento: Venta, Pedido por encargo y Cotización',
                definicion: 'Cada registro de la pantalla Ventas es de uno de tres tipos.',
                puntos: [
                    'Venta: una venta normal. Descuenta inventario al registrarla y cuenta como ingreso.',
                    'Pedido por encargo: una venta que se entrega en una fecha futura (cajas de regalo, eventos). Exige fecha de entrega. Descuenta inventario al registrarlo y cuenta como venta; normalmente se paga un anticipo.',
                    'Cotización: una propuesta de precios para el cliente. NO descuenta inventario, NO cuenta como venta y no tiene estado. Es válida hasta una fecha (15 días si no indicas otra).',
                ],
            },
            {
                id: 'cotizacion-convertir',
                termino: 'Convertir una cotización',
                definicion: 'Cuando el cliente acepta la cotización, la conviertes en Venta o Pedido por encargo con un clic desde su detalle.',
                puntos: [
                    'Descuenta los productos del inventario (si no alcanzan, no deja convertir).',
                    'La deja en estado «Pendiente», con la fecha y hora de hoy.',
                    'Se actualiza el costo de los productos al de ese día. Se respetan los precios cotizados.',
                    'Si la cotización ya venció, el sistema te avisa y te pide confirmar; también te muestra los productos cuyo precio cambió desde que cotizaste.',
                    'El cupón se vuelve a validar: si ya se venció o se agotó, no deja convertir hasta que lo quites.',
                ],
            },
            {
                id: 'valida-hasta',
                termino: 'Válida hasta (vigencia de la cotización)',
                definicion: 'La fecha hasta la que el cliente puede aceptar los precios de la cotización. Aparece en el PDF que le envías.',
            },
            {
                id: 'estados-de-venta',
                termino: 'Estados de una venta',
                definicion: 'Indican en qué punto está la venta. Se cambian desde la lista, en la columna Estado.',
                puntos: [
                    'Pendiente: recién registrada, todavía no se prepara o entrega.',
                    'Procesando: se está preparando o está en camino.',
                    'Completada: ya se entregó al cliente.',
                    'Cancelada: la venta no se llevó a cabo. Los productos regresan al inventario y deja de contar como ingreso.',
                    'Reembolsada: se devolvió el dinero al cliente. Igual que Cancelada: regresa el inventario y no cuenta como ingreso; además se registra la devolución del dinero.',
                ],
                ojo: 'Si reactivas una venta Cancelada o Reembolsada (cambias su estado a otro), el sistema vuelve a descontar el inventario y, si no alcanza, no te deja.',
            },
            {
                id: 'estado-de-pago',
                termino: 'Estado de pago',
                definicion: 'Dice si el cliente ya pagó. Se calcula solo, según los pagos registrados. No aplica a cotizaciones ni a ventas canceladas o reembolsadas.',
                puntos: [
                    'Pagada: no queda saldo pendiente.',
                    'Parcial: el cliente abonó algo, pero todavía debe y no está vencido.',
                    'Sin pagar: no ha pagado nada y aún está dentro del plazo.',
                    'Vencida: todavía debe y ya pasó la fecha de vencimiento (aunque haya abonado).',
                ],
            },
            {
                id: 'forma-de-pago',
                termino: 'Forma de pago: Contado o Crédito',
                definicion: 'Cómo va a pagar el cliente.',
                puntos: [
                    'Contado: paga todo al momento. Si eliges un método (efectivo, tarjeta, transferencia, cheque) se registra el pago completo; si eliges «Aún sin pagar», la venta queda por cobrar.',
                    'Crédito: el cliente paga después, con uno o varios abonos. Tiene fecha de vencimiento y puedes registrar un abono inicial al crear la venta.',
                ],
            },
            {
                id: 'vencimiento-credito',
                termino: 'Fecha de vencimiento (crédito)',
                definicion: 'El último día para que el cliente pague una venta a crédito. Si no la escribes, se calcula con los días de crédito del cliente (o 30 días si no tiene).',
                ejemplo: 'Venta del 1 de diciembre a un cliente con 15 días de crédito → vence el 16 de diciembre.',
            },
            {
                id: 'abono',
                termino: 'Abono, pago y saldo',
                definicion: 'Un abono es un pago parcial. El saldo es lo que todavía falta por pagar.',
                formula: 'Saldo = Total de la venta − Suma de los pagos',
                puntos: [
                    'Los abonos se registran en el detalle de la venta (icono del ojo), con fecha, método y referencia (por ejemplo, el número de boleta).',
                    'No se puede abonar más que el saldo pendiente.',
                    'Los métodos de pago son: efectivo, tarjeta, transferencia y cheque.',
                ],
            },
            {
                id: 'anticipo',
                termino: 'Anticipo',
                definicion: 'Un abono que el cliente paga por adelantado, común en pedidos por encargo (por ejemplo, el 50 % al hacer el pedido). Se registra como abono inicial.',
            },
            {
                id: 'reembolso',
                termino: 'Reembolso (devolución del dinero)',
                definicion: 'Cuando marcas una venta como «Reembolsada», el sistema registra automáticamente un pago negativo en rojo por lo que el cliente había pagado, para que quede claro que el dinero se devolvió.',
                puntos: ['El reembolso no se puede borrar a mano; si reactivas la venta, se deshace solo y vuelven a contar los pagos originales.', 'Cancelar una venta NO genera reembolso.'],
            },
            {
                id: 'descuentos',
                termino: 'Descuentos: por línea, general y cupón',
                definicion: 'Una venta puede tener tres tipos de descuento, que se aplican en este orden:',
                puntos: [
                    '1. Descuento por línea (%): solo sobre un producto de la venta.',
                    '2. Descuento general (% o Q): sobre el subtotal de toda la venta ya con los descuentos de línea.',
                    '3. Cupón: sobre lo que quedó después de los dos descuentos anteriores.',
                    'Al final se suma el costo de envío (si es a domicilio).',
                ],
                formula: 'Total = (Líneas con su descuento − Descuento general − Cupón) + Envío',
                ejemplo: '10 barras a Q28 con 10 % de descuento = Q252, más una caja de Q210 → subtotal Q462. Descuento general de 10 % = −Q46.20 → Q415.80. Cupón de Q25 → Q390.80. Envío Q20 → TOTAL Q410.80.',
            },
            {
                id: 'precio-guardado',
                termino: 'Precio y costo guardados en la venta',
                definicion: 'Cada línea de una venta guarda el precio con el que se vendió y lo que costó producirla ese día. Si después cambias el precio de un producto o sube el cacao, las ventas anteriores NO cambian.',
                puntos: ['Puedes vender a un precio distinto al de lista escribiéndolo en la línea; esa venta se guarda con ese precio.', 'Por eso los reportes de meses anteriores son estables.'],
            },
            {
                id: 'tipo-de-entrega',
                termino: 'Tipo de entrega y costo de envío',
                definicion: 'Cómo recibe el cliente su pedido.',
                puntos: [
                    'En tienda: se entrega en el mismo lugar de la venta.',
                    'A domicilio: se lleva al cliente. Pide dirección y permite cobrar un costo de envío, que se suma al total.',
                    'Recoger en tienda: el cliente pasa a recogerlo después.',
                    'La fecha de entrega es opcional, salvo en los pedidos por encargo, donde es obligatoria.',
                ],
            },
            {
                id: 'hora-de-venta',
                termino: 'Fecha y hora de la venta',
                definicion: 'Cuándo ocurrió realmente la venta. La hora se llena sola con la hora actual, pero puedes corregirla si anotas una venta que ya pasó. Con esa hora se arma el reporte «Ventas por hora».',
            },
            {
                id: 'por-cobrar-ventas',
                termino: 'Tarjetas de arriba: Por cobrar, Saldo vencido, Pedidos por entregar y Cotizaciones abiertas',
                definicion: 'Un resumen rápido sobre todas tus ventas (no cambia con los filtros).',
                puntos: [
                    'Por cobrar: dinero que los clientes te deben hoy.',
                    'Saldo vencido: la parte de lo anterior cuyo plazo ya pasó.',
                    'Pedidos por entregar: pedidos por encargo con fecha de entrega próxima y que todavía no están Completados.',
                    'Cotizaciones abiertas: cotizaciones vigentes que aún no se convierten.',
                ],
            },
            {
                id: 'pdf-cliente',
                termino: 'PDF para el cliente',
                definicion: 'En el detalle de cada cotización, pedido o venta hay un botón para descargar un PDF con el logo y los datos de tu negocio, los datos del cliente, el detalle con descuentos, los totales y las condiciones. Está pensado para enviarlo al cliente.',
                ojo: 'Los datos de tu negocio (teléfono, correo, dirección, NIT) salen del archivo de configuración; si faltan, no se imprimen.',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Clientes
    {
        id: 'clientes',
        titulo: 'Clientes',
        icono: '👥',
        ruta: 'clientes',
        resumen: 'Quiénes te compran, cómo atenderlos mejor y cuánto te deben.',
        terminos: [
            {
                id: 'tipo-de-cliente',
                termino: 'Tipo de cliente',
                definicion: 'Una clasificación para segmentar tu cartera.',
                puntos: ['Consumidor final: una persona que compra para sí o para regalar.', 'Empresa: compra para su negocio u organización (regalos corporativos, eventos).', 'Restaurante u hotel: compra con regularidad para vender o servir.', 'Revendedor: compra para volver a vender tus productos (por ejemplo, una pastelería o tienda).'],
            },
            {
                id: 'descuento-habitual',
                termino: 'Descuento habitual',
                definicion: 'Un porcentaje que el cliente recibe de forma permanente (por ejemplo, 15 % a un revendedor). Al elegir ese cliente en una venta nueva, el descuento se sugiere solo; puedes cambiarlo.',
            },
            {
                id: 'dias-de-credito',
                termino: 'Días de crédito',
                definicion: 'El plazo que le das al cliente para pagar. Se usa para calcular el vencimiento de sus ventas a crédito. 0 significa que paga de contado.',
            },
            {
                id: 'preferencias-alergias',
                termino: 'Preferencias o alergias',
                definicion: 'Lo que debes recordar al venderle: «sin lactosa», «alérgico a frutos secos», «prefiere chocolate amargo». En la lista aparece un ⚠ junto al nombre de quien tiene algo anotado.',
            },
            {
                id: 'notas-internas',
                termino: 'Notas internas',
                definicion: 'Información para tu equipo que el cliente nunca ve: horarios de entrega, persona de contacto, acuerdos especiales.',
            },
            {
                id: 'cumpleanos',
                termino: 'Cumpleaños',
                definicion: 'La fecha de nacimiento (el año no se muestra). Sirve para felicitar y enviar promociones. Arriba de la lista aparecen los cumpleaños de los próximos 30 días.',
            },
            {
                id: 'total-comprado',
                termino: 'Total comprado, Ventas y Saldo pendiente (por cliente)',
                definicion: 'Resumen de la relación con cada cliente.',
                puntos: ['Ventas: cuántas compras ha hecho (sin contar cotizaciones).', 'Total comprado: lo que ha comprado en ventas válidas.', 'Saldo pendiente: lo que todavía te debe (en rojo).'],
            },
            {
                id: 'por-que-no-borrar-cliente',
                termino: '¿Por qué no puedo eliminar un cliente?',
                definicion: 'Un cliente que tiene ventas o cotizaciones no se puede eliminar, porque se perdería su historial. Solo se eliminan clientes que nunca tuvieron movimientos.',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Cupones
    {
        id: 'cupones',
        titulo: 'Cupones',
        icono: '🎟️',
        ruta: 'cupones.index',
        resumen: 'Códigos de descuento para promociones.',
        terminos: [
            {
                id: 'codigo-cupon',
                termino: 'Código, tipo y valor',
                definicion: 'El código es lo que se escribe en la venta (por ejemplo CUMPLE15; no distingue mayúsculas). El tipo puede ser Porcentaje (descuenta un % de la compra) o Monto fijo (descuenta una cantidad en quetzales).',
            },
            {
                id: 'compra-minima',
                termino: 'Compra mínima',
                definicion: 'El monto mínimo que debe tener la compra para poder usar el cupón. Se mide después de los demás descuentos.',
            },
            {
                id: 'limite-de-usos',
                termino: 'Límite de usos',
                definicion: 'Cuántas veces puede usarse el cupón en total. Vacío significa ilimitado. Las ventas canceladas o reembolsadas no cuentan como uso.',
            },
            {
                id: 'vigencia-cupon',
                termino: 'Vigencia',
                definicion: 'Las fechas entre las que el cupón se puede usar. Sin fechas, no vence.',
            },
            {
                id: 'estados-cupon',
                termino: 'Estados de un cupón',
                definicion: 'Se muestran en la lista.',
                puntos: ['Activo: se puede usar hoy.', 'Programado: todavía no empieza su vigencia.', 'Vencido: ya pasó su fecha final.', 'Agotado: alcanzó su límite de usos.', 'Inactivo: lo desactivaste tú.'],
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Productos
    {
        id: 'productos',
        titulo: 'Productos y recetas',
        icono: '🍫',
        ruta: 'productos',
        resumen: 'Lo que vendes: precio, receta, costo real y margen.',
        terminos: [
            {
                id: 'sku-barras',
                termino: 'SKU y código de barras',
                definicion: 'El SKU es un código interno único para identificar el producto (por ejemplo CHOC-001); no puede repetirse. El código de barras es el que traen los empaques para lectores. Puedes buscar por cualquiera de los dos.',
            },
            {
                id: 'receta',
                termino: 'Receta',
                definicion: 'La lista de materias primas que lleva UNA unidad del producto y en qué cantidad. Con la receta el sistema calcula el costo del producto y descuenta la materia prima al producir.',
                ejemplo: 'Una barra de 100 g lleva 0.07 kg de cacao, 0.02 kg de azúcar y 1 caja de empaque.',
                ojo: 'Un producto sin receta no se puede producir y sus ventas muestran un costo de Q0, lo que infla el margen. El dashboard te avisa cuando vendes productos sin receta.',
            },
            {
                id: 'costo-materia-producto',
                termino: 'Costo de materia prima del producto',
                definicion: 'Lo que cuestan los ingredientes de una unidad, según su receta y el costo actual de cada materia prima.',
                formula: 'Suma de (cantidad de cada materia prima en la receta × su costo unitario)',
            },
            {
                id: 'mano-de-obra',
                termino: 'Mano de obra y gastos por unidad',
                definicion: 'Un costo extra por unidad que no son ingredientes: el tiempo de quien lo elabora, gas, energía... Lo defines tú en el producto y se suma al costo real.',
            },
            {
                id: 'costo-real',
                termino: 'Costo real',
                definicion: 'Lo que realmente te cuesta producir una unidad.',
                formula: 'Costo de materia prima + Mano de obra y gastos por unidad',
            },
            {
                id: 'margen-producto',
                termino: 'Margen del producto',
                definicion: 'Lo que ganas por cada unidad, en quetzales y en porcentaje del precio.',
                formula: 'Margen (Q) = Precio − Costo real.   Margen (%) = Margen ÷ Precio × 100',
                ejemplo: 'Precio Q28, costo real Q10 → ganas Q18 por barra, un margen de 64 %.',
                puntos: ['El margen se pinta en rojo si es menor a 40 %, en ámbar entre 40 % y 60 %, y en verde si es mayor a 60 %.', 'No es lo mismo que la utilidad operativa: el margen del producto no descuenta alquiler, sueldos ni otros gastos.'],
            },
            {
                id: 'existencias-producto',
                termino: 'Existencias (cantidad disponible) y stock mínimo',
                definicion: 'Las existencias son las unidades que tienes listas para vender. El stock mínimo es el nivel al que quieres que el sistema te avise para producir más.',
                ojo: 'Las existencias solo se escriben al crear el producto. Después cambian solas con la Producción (suben), las Ventas (bajan) y los Conteos físicos (corrigen). Así siempre queda registro de por qué cambió el inventario.',
            },
            {
                id: 'vida-util',
                termino: 'Vida útil (días)',
                definicion: 'Cuántos días dura el producto desde que se produce. Con ese dato, cada lote que produces recibe automáticamente su fecha de vencimiento.',
                ejemplo: 'Bombones con 45 días de vida útil, producidos el 1 de diciembre → vencen el 15 de enero.',
            },
            {
                id: 'imagen-producto',
                termino: 'Imagen del producto',
                definicion: 'Una foto (JPG, PNG o WEBP de hasta 2 MB) que aparece en la lista de productos.',
            },
            {
                id: 'por-que-no-borrar-producto',
                termino: '¿Por qué no puedo eliminar un producto?',
                definicion: 'No se puede eliminar un producto que ya aparece en ventas o que tiene producción registrada, porque se perdería el historial de ventas y de lotes. Si ya no lo vendes, déjalo sin existencias.',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Materias primas
    {
        id: 'materias-primas',
        titulo: 'Materias primas',
        icono: '🌰',
        ruta: 'materiasPrimas.index',
        resumen: 'Los ingredientes y empaques con los que fabricas.',
        terminos: [
            {
                id: 'materia-prima',
                termino: 'Materia prima',
                definicion: 'Cualquier cosa que consumes para fabricar: cacao, azúcar, leche en polvo, crema, almendras, café, esencias y también las cajas de empaque.',
            },
            {
                id: 'unidad-de-medida',
                termino: 'Unidad de medida',
                definicion: 'Cómo se cuenta: kilogramos (kg), litros (L) o unidades. La cantidad de la receta y las compras usan esa misma unidad.',
            },
            {
                id: 'costo-unitario',
                termino: 'Costo unitario',
                definicion: 'Lo que cuesta una unidad de medida (un kilo, un litro, una caja). Se actualiza solo con el último precio pagado cada vez que recibes una orden de compra.',
            },
            {
                id: 'valor-en-inventario',
                termino: 'Valor en inventario (materia prima)',
                definicion: 'Cuánto dinero tienes en esa materia prima.',
                formula: 'Cantidad disponible × Costo unitario',
            },
            {
                id: 'usada-en',
                termino: 'Usada en',
                definicion: 'Los productos cuya receta lleva esa materia prima. Una materia prima que está en alguna receta no se puede eliminar.',
            },
            {
                id: 'ajustar-inventario',
                termino: 'Ajustar inventario',
                definicion: 'Aumentar o disminuir la cantidad disponible por una razón concreta (merma, derrame, humedad, regalo). Cada ajuste queda registrado en Compras como «ajuste», con quién lo hizo y cuándo.',
                ojo: 'La cantidad disponible no se puede editar directamente en el formulario de la materia prima; usa Ajustar inventario o un Conteo físico.',
            },
            {
                id: 'historial-de-precios',
                termino: 'Historial de precios',
                definicion: 'El botón del gráfico en cada materia prima muestra cómo ha cambiado su precio, cuánto subió desde la primera compra y qué proveedor es el más barato (último precio, promedio, mínimo y máximo por proveedor).',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Producción
    {
        id: 'produccion',
        titulo: 'Producción, lotes y vencimientos',
        icono: '🏭',
        ruta: 'produccion.index',
        resumen: 'Fabricar productos, saber qué lote es cada uno y cuándo vence.',
        terminos: [
            {
                id: 'registrar-produccion',
                termino: 'Registrar una producción',
                definicion: 'Avisar al sistema que fabricaste una cantidad de un producto. Es lo que mantiene cuadrados los dos inventarios.',
                puntos: [
                    'Descuenta la materia prima que lleva la receta, multiplicada por las unidades producidas.',
                    'Suma las unidades al inventario del producto.',
                    'Crea el lote con su fecha de vencimiento.',
                    'Si falta materia prima, el sistema no te deja registrarla y te dice cuál falta.',
                ],
                ejemplo: 'Produces 50 barras con receta de 0.07 kg de cacao: se descuentan 3.5 kg de cacao y se suman 50 barras.',
            },
            {
                id: 'lote',
                termino: 'Lote',
                definicion: 'Un grupo de unidades fabricadas juntas, con un código y una misma fecha de vencimiento. Si hay un problema de calidad, el lote te dice exactamente qué producto es.',
                puntos: ['Si no escribes un código, el sistema crea uno automático con la fecha y el producto (por ejemplo L261202-01).'],
            },
            {
                id: 'fecha-de-vencimiento',
                termino: 'Fecha de vencimiento',
                definicion: 'El día en que el lote deja de ser vendible. Si no la escribes, se calcula con la vida útil del producto. Las materias primas también pueden tener vencimiento cuando las compras.',
            },
            {
                id: 'costo-de-produccion',
                termino: 'Costo de materia de la producción',
                definicion: 'Lo que costó la materia prima consumida en ese lote, y el costo por unidad, que se muestra en el historial.',
            },
            {
                id: 'lotes-en-existencia',
                termino: 'Lotes en existencia',
                definicion: 'La lista de lotes que todavía tienen unidades. Como las ventas no apuntan a un lote específico, el sistema asume que se vende primero lo más antiguo; por eso las existencias actuales se asignan a los lotes más recientes.',
                ejemplo: 'Produjiste 40 barras en octubre y 30 en noviembre, y hoy tienes 30 en existencia: el sistema considera que las 30 son las de noviembre.',
            },
            {
                id: 'estados-de-lote',
                termino: 'Estados del lote',
                definicion: 'Indican qué tan cerca está de vencer.',
                puntos: ['Vigente: le falta más de 14 días para vencer.', 'Por vencer: vence en 14 días o menos.', 'Vencido: ya pasó su fecha.', 'Sin vencimiento: no tiene fecha (por ejemplo, las cajas de empaque).'],
            },
            {
                id: 'sin-lote',
                termino: 'Sin lote registrado',
                definicion: 'Unidades que tienes en existencia pero que no vienen de ninguna producción registrada, por ejemplo, el inventario con el que empezaste a usar el sistema.',
            },
            {
                id: 'anular-produccion',
                termino: 'Anular una producción',
                definicion: 'Deshace una producción registrada por error: devuelve la materia prima y resta las unidades. Solo se puede si esas unidades todavía están en inventario (si ya se vendieron, no se puede).',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Conteo físico
    {
        id: 'conteo',
        titulo: 'Conteo físico de inventario',
        icono: '📋',
        ruta: 'conteos.index',
        resumen: 'Comparar lo que dice el sistema contra lo que realmente hay en bodega.',
        terminos: [
            {
                id: 'que-es-conteo',
                termino: '¿Qué es un conteo físico?',
                definicion: 'Cuentas con tus manos lo que hay en bodega o vitrina y lo comparas con lo que dice el sistema. Sirve para encontrar pérdidas, mermas, errores o robos, y dejar el inventario correcto.',
            },
            {
                id: 'conteo-borrador-aplicado',
                termino: 'Borrador y Aplicado',
                definicion: 'Un conteo nuevo nace como Borrador: puedes ir anotando las cantidades contadas y guardarlas sin que cambie nada en el inventario. Al presionar «Aplicar al inventario» pasa a Aplicado y el inventario se corrige. Un conteo aplicado queda como historial y no se puede borrar.',
            },
            {
                id: 'segun-sistema-contado',
                termino: 'Según sistema, Contado y Diferencia',
                definicion: '«Según sistema» es la foto del inventario al crear el conteo. «Contado» es lo que tú cuentas. La diferencia es contado menos sistema; negativa significa faltante y positiva, sobrante. También se muestra su valor en quetzales.',
                formula: 'Diferencia = Cantidad contada − Cantidad según el sistema',
            },
            {
                id: 'como-se-aplica',
                termino: 'Cómo se aplica un conteo',
                definicion: 'Se suma la diferencia al inventario actual (no se reemplaza por lo contado), así las ventas que ocurrieron mientras contabas no se pierden. El inventario nunca queda en negativo. En las materias primas, cada diferencia deja un ajuste registrado en Compras; los artículos que no contaste no se tocan.',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Compras
    {
        id: 'compras',
        titulo: 'Compras y órdenes de compra',
        icono: '🛒',
        ruta: 'compras.index',
        resumen: 'Cómo entra la materia prima: pedidos a proveedores, recepción y pago.',
        terminos: [
            {
                id: 'compra-ajuste',
                termino: 'Compra y Ajuste',
                definicion: 'Los dos tipos de movimiento del módulo Compras.',
                puntos: [
                    'Compra: materia prima que entra. Suma al inventario y cuenta como «gasto en materia prima».',
                    'Ajuste: una corrección manual del inventario (positiva o negativa), por merma, un conteo físico o un error. No es un gasto de compra.',
                ],
            },
            {
                id: 'categoria-compra',
                termino: 'Categoría de la compra',
                definicion: 'Una etiqueta para clasificar la compra: Materia prima, Empaque, Inventario (para ajustes), Insumos u Otros.',
            },
            {
                id: 'vence-compra',
                termino: 'Vence (lote comprado)',
                definicion: 'La fecha de vencimiento de la materia prima comprada. Con ella el sistema te avisa cuando está por vencer.',
            },
            {
                id: 'orden-de-compra',
                termino: 'Orden de compra',
                definicion: 'Un pedido formal a un proveedor, con número (OC-0001, OC-0002...), las materias primas, cantidades y costos, y la fecha en que esperas recibirlo. Te permite saber qué pediste, qué ya llegó y qué debes pagar.',
            },
            {
                id: 'estados-orden',
                termino: 'Estados de una orden',
                definicion: 'Una orden pasa por estos pasos.',
                puntos: [
                    'Pedida: ya hiciste el pedido, pero la mercadería no ha llegado. Puedes editarla o cancelarla. Si pasó la fecha esperada, se marca «Pedida · atrasada».',
                    'Recibida: ya llegó. Al recibirla, el sistema suma la cantidad al inventario, crea las compras correspondientes y actualiza el último costo de cada materia prima.',
                    'Cancelada: se anuló antes de recibirse (y antes de pagarse).',
                ],
            },
            {
                id: 'estado-pago-orden',
                termino: 'Pago de la orden: Pagada, Por pagar y vencida',
                definicion: 'Aparte del estado, la orden tiene un estado de pago.',
                puntos: [
                    'Por pagar: ya recibiste la mercadería y todavía no la pagas.',
                    'Por pagar · vencida: ya pasó el plazo del proveedor (fecha de recepción + días de crédito del proveedor).',
                    'Pagada: registraste el pago con fecha y método.',
                ],
                ojo: 'Una orden pagada ya no se puede editar ni cancelar. Una orden recibida no se puede eliminar porque ya movió el inventario.',
            },
            {
                id: 'compras-de-orden',
                termino: 'Compras que vienen de una orden',
                definicion: 'Cada línea de una orden recibida genera una compra. Esas compras no se eliminan por separado ni se les cambia la cantidad, el monto o la materia prima, para que siempre coincidan con la orden. Si hay una diferencia real, se corrige con un ajuste de inventario.',
            },
            {
                id: 'por-pagar-proveedores',
                termino: 'Por pagar a proveedores',
                definicion: 'Lo que debes a tus proveedores: el total de las órdenes recibidas que aún no has pagado.',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Proveedores
    {
        id: 'proveedores',
        titulo: 'Proveedores',
        icono: '🚚',
        ruta: 'proveedores.index',
        resumen: 'A quién le compras y en qué condiciones.',
        terminos: [
            {
                id: 'datos-proveedor',
                termino: 'Datos del proveedor',
                definicion: 'Nombre, persona de contacto, teléfono, correo, NIT y dirección, para tenerlos a la mano al hacer un pedido.',
            },
            {
                id: 'condiciones-comerciales',
                termino: 'Días de crédito y condiciones comerciales',
                definicion: 'Los días de crédito son el plazo que el proveedor te da para pagar (0 es de contado). Las condiciones son notas libres: pedido mínimo, descuentos, días de entrega.',
            },
            {
                id: 'total-comprado-proveedor',
                termino: 'Total comprado, Por pagar y Última compra',
                definicion: 'Resumen de la relación con el proveedor: cuánto le has comprado en total, cuánto le debes ahora y cuándo fue la última compra.',
            },
            {
                id: 'activo-inactivo',
                termino: 'Activo o Inactivo',
                definicion: 'Un proveedor Inactivo ya no aparece al crear compras u órdenes nuevas, pero se conserva su historial. Un proveedor con compras u órdenes no se puede eliminar; márcalo como inactivo.',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Gastos
    {
        id: 'gastos',
        titulo: 'Gastos de operación',
        icono: '💡',
        ruta: 'gastos.index',
        resumen: 'Lo que cuesta mantener el negocio abierto.',
        terminos: [
            {
                id: 'que-es-gasto',
                termino: '¿Qué se registra como gasto?',
                definicion: 'Alquiler del local, luz, agua e internet, sueldos, combustible y transporte, publicidad, mantenimiento, impuestos y cualquier otro costo del negocio que no sea materia prima.',
                ojo: 'Las compras de materia prima NO se registran aquí: ya se cuentan en el costo de lo vendido (si las pusieras también como gasto, se descontarían dos veces).',
            },
            {
                id: 'gasto-vs-compra',
                termino: 'Gasto frente a compra',
                definicion: 'Compra = materia prima que entra a bodega. Gasto = dinero que pagas para operar. Con los gastos el sistema calcula la utilidad operativa, que es la ganancia real.',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Metas
    {
        id: 'metas',
        titulo: 'Metas mensuales',
        icono: '🎯',
        ruta: 'metas.index',
        resumen: 'Cuánto quieres vender cada mes y cómo vas.',
        terminos: [
            {
                id: 'meta-mensual',
                termino: 'Meta mensual',
                definicion: 'El monto de ventas que quieres lograr en cada mes del año. Un mes sin monto queda «sin meta». Puedes aplicar la misma meta a los 12 meses con un clic y ajustar después.',
            },
            {
                id: 'cumplimiento',
                termino: 'Cumplimiento y diferencia',
                definicion: 'El cumplimiento es el porcentaje de la meta que ya vendiste; la diferencia es cuánto te sobra (+) o te falta (−).',
                formula: 'Cumplimiento = Ventas reales ÷ Meta × 100',
                puntos: ['La barra es verde a partir de 100 %, ámbar entre 70 % y 99 %, y roja por debajo de 70 %.'],
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Reportes
    {
        id: 'reportes',
        titulo: 'Reportes',
        icono: '📈',
        ruta: 'reportes.index',
        resumen: 'Análisis detallados para tomar decisiones: qué vendes, a quién, cuándo y cuánto ganas.',
        terminos: [
            {
                id: 'ventas-margen-producto',
                termino: 'Ventas y margen por producto',
                definicion: 'Por cada producto: unidades vendidas, ingresos, costo real, margen en quetzales y margen %. Te dice qué productos dejan más dinero (no siempre son los que más se venden).',
                puntos: ['Los ingresos son los de cada línea, antes de los descuentos generales y cupones.', 'El costo real es el de materia prima más mano de obra del día en que se vendió.', 'Un margen menor a 40 % aparece en rojo.'],
            },
            {
                id: 'ventas-categoria',
                termino: 'Ventas por categoría',
                definicion: 'Lo mismo que el reporte anterior, pero agrupando los productos por categoría (Barras, Bombones, Bebidas...).',
            },
            {
                id: 'ventas-usuario',
                termino: 'Ventas por usuario',
                definicion: 'Cuántas ventas y cuánto dinero registró cada persona del equipo, y su ticket promedio.',
            },
            {
                id: 'ventas-dia-hora',
                termino: 'Ventas por día de la semana y por hora',
                definicion: 'En qué días y a qué horas vendes más. Sirve para decidir turnos, producción y promociones. La hora es la hora real de la venta.',
            },
            {
                id: 'mejores-clientes',
                termino: 'Mejores clientes',
                definicion: 'Los 10 clientes que más compraron en el período, con número de compras, total, ticket promedio y última compra.',
            },
            {
                id: 'clientes-por-recuperar',
                termino: 'Clientes por recuperar',
                definicion: 'Clientes que ya compraron antes pero llevan más de cierto número de días sin comprar (45 por defecto; lo puedes cambiar). Aparecen primero los que más han comprado en total, con su teléfono y preferencias, para contactarlos.',
            },
            {
                id: 'productos-sin-rotacion',
                termino: 'Productos sin rotación',
                definicion: 'Productos que tienes en existencia y no se han vendido en los últimos días (60 por defecto). Muestran el dinero que tienes parado en ellos (a costo) y los días sin vender. Considera una promoción o dejar de producirlos.',
            },
            {
                id: 'antiguedad-de-saldos',
                termino: 'Cuentas por cobrar: antigüedad de saldos',
                definicion: 'Cuánto te debe cada cliente, separado según cuánto tiempo lleva vencido.',
                puntos: [
                    'Corriente: todavía no vence.',
                    '1–30 días: venció hace entre 1 y 30 días.',
                    '31–60 días: venció hace entre 31 y 60 días.',
                    'Más de 60: venció hace más de dos meses; es lo más urgente (y lo más difícil de recuperar).',
                    'Los días se cuentan desde la fecha de vencimiento; si la venta no tiene vencimiento, desde la fecha de la venta.',
                ],
            },
            {
                id: 'cuentas-por-pagar',
                termino: 'Cuentas por pagar a proveedores',
                definicion: 'Lo que debes, agrupado por proveedor: órdenes recibidas sin pagar, cuándo vencen y si ya están vencidas.',
            },
            {
                id: 'gastos-por-categoria',
                termino: 'Gastos por categoría',
                definicion: 'En qué se va el dinero de operación: cuánto gastaste en alquiler, sueldos, servicios...',
            },
            {
                id: 'resumen-de-resultados',
                termino: 'Resumen de resultados',
                definicion: 'Las tarjetas de arriba del reporte: ventas, costo real de lo vendido, margen bruto, gastos de operación y utilidad operativa (con su margen).',
                formula: 'Margen bruto = Ventas − Costo real.   Utilidad operativa = Margen bruto − Gastos de operación',
            },
        ],
    },

    // ------------------------------------------------------------------------------------------------ Uso general
    {
        id: 'uso-general',
        titulo: 'Buscar, filtrar, exportar y otras ayudas',
        icono: '🛠️',
        ruta: 'dashboard',
        resumen: 'Cómo moverte con soltura por las listas del sistema.',
        terminos: [
            {
                id: 'buscar-filtrar',
                termino: 'Búsqueda y filtros',
                definicion: 'La mayoría de las listas tienen un cuadro de búsqueda y filtros (por cliente, estado, tipo, fechas...). La búsqueda espera un instante a que termines de escribir. Los filtros se combinan entre sí y quedan en la dirección de la página, así que puedes guardarla o compartirla.',
            },
            {
                id: 'ordenar',
                termino: 'Ordenar',
                definicion: 'Haz clic en el título de una columna para ordenar la lista por ella; otro clic invierte el orden. La flecha indica la dirección.',
            },
            {
                id: 'paginacion',
                termino: 'Paginación',
                definicion: 'Las listas más grandes (Ventas, Clientes, Compras, Gastos) muestran 15 registros por página y cargan solo esa página, para que el sistema siga siendo rápido aunque tengas años de datos. Abajo está el total de registros y los botones Anterior y Siguiente.',
            },
            {
                id: 'exportar',
                termino: 'Exportar a Excel y a PDF',
                definicion: 'Los botones «Exportar Excel» y «PDF» descargan lo que estás viendo, con todos los filtros aplicados y TODAS las filas (no solo la página actual). El Excel trae formato de moneda, filtros y totales; el PDF está listo para imprimir o enviar.',
            },
            {
                id: 'ver-editar-eliminar',
                termino: 'Iconos de acciones',
                definicion: 'El ojo abre el detalle, el lápiz edita y el bote de basura elimina. Algunos registros no se pueden eliminar si tienen historial (clientes con ventas, productos vendidos, proveedores con compras); el sistema te explica el motivo.',
            },
            {
                id: 'menu',
                termino: 'El menú superior',
                definicion: 'Agrupa las pantallas: Ventas (Ventas, Clientes, Cupones), Inventario (Productos, Materias primas, Producción y lotes, Conteo físico), Compras (Compras, Órdenes de compra, Proveedores) y Finanzas (Gastos, Metas, Reportes). El Dashboard y este Glosario están a un clic.',
            },
        ],
    },
];

// ------------------------------------------------------------------------------------------------ Guías paso a paso
export const GUIAS = [
    {
        id: 'guia-venta-credito',
        titulo: 'Registrar una venta a crédito',
        ruta: 'ventas.index',
        pasos: [
            'Entra a Ventas y presiona «Agregar Venta».',
            'Elige el cliente (se sugiere su descuento habitual) y agrega los productos con su cantidad.',
            'En «Forma de pago» elige «Crédito». La fecha de vencimiento se calcula con los días de crédito del cliente; puedes cambiarla.',
            'Si el cliente da un anticipo, escríbelo en «Abono inicial» y elige el método.',
            'Presiona Guardar. La venta queda con estado de pago «Parcial» o «Sin pagar».',
            'Cuando el cliente pague, abre el detalle (icono del ojo) y usa «Registrar abono».',
        ],
    },
    {
        id: 'guia-cotizacion',
        titulo: 'Enviar una cotización y convertirla en venta',
        ruta: 'ventas.index',
        pasos: [
            'En Ventas presiona el botón azul «Cotización».',
            'Elige el cliente, los productos, los descuentos y la fecha «Válida hasta». No descuenta inventario.',
            'Guarda y abre el detalle de la cotización (icono del ojo).',
            'Presiona «Descargar cotización PDF» y envíaselo al cliente por correo o WhatsApp.',
            'Si el cliente acepta, en el mismo detalle presiona «Convertir en venta» o «Convertir en pedido». Ahí sí se descuenta el inventario.',
        ],
    },
    {
        id: 'guia-produccion',
        titulo: 'Fabricar un producto y registrar la producción',
        ruta: 'produccion.index',
        pasos: [
            'Asegúrate de que el producto tenga su receta (Productos → icono de la receta).',
            'Entra a Producción y lotes y presiona «Registrar producción».',
            'Elige el producto y las unidades. El sistema te muestra qué materia prima gastará y si alcanza.',
            'Revisa la fecha de vencimiento (se calcula con la vida útil) y guarda.',
            'Listo: bajó la materia prima, subió el producto y se creó el lote.',
        ],
    },
    {
        id: 'guia-orden-de-compra',
        titulo: 'Pedir, recibir y pagar materia prima',
        ruta: 'ordenes-compra.index',
        pasos: [
            'En Órdenes de compra presiona «Nueva orden de compra».',
            'Elige el proveedor, las materias primas, cantidades y costos, y la fecha en que esperas recibirla.',
            'Cuando llegue la mercadería, presiona «Recibir» en esa orden y confirma la fecha. El inventario sube.',
            'Cuando pagues al proveedor, presiona «Pagar» y elige la fecha y el método.',
        ],
    },
    {
        id: 'guia-corregir-inventario',
        titulo: 'Corregir el inventario cuando no cuadra',
        ruta: 'conteos.index',
        pasos: [
            'Entra a Conteo físico y presiona «Nuevo conteo». Elige si cuentas productos o materias primas.',
            'Cuenta lo que hay y escribe la cantidad en la columna «Contado». Guarda el conteo las veces que quieras.',
            'Revisa las diferencias y su valor en quetzales.',
            'Presiona «Aplicar al inventario». Para una sola materia prima también puedes usar «Ajustar inventario» en Materias primas.',
        ],
    },
    {
        id: 'guia-cierre-de-mes',
        titulo: 'Revisar cómo te fue en el mes',
        ruta: 'reportes.index',
        pasos: [
            'Registra todos los gastos del mes en Gastos de operación (alquiler, luz, sueldos...).',
            'Entra al Dashboard y elige «Este mes»: revisa ventas, margen y utilidad operativa.',
            'Mira el avance de tu meta y, en Metas mensuales, ajusta la del próximo mes.',
            'Entra a Reportes: qué productos dejan más margen, qué clientes recuperar y cuánto te deben.',
            'Descarga el reporte completo en PDF o Excel si necesitas compartirlo.',
        ],
    },
];

// ------------------------------------------------------------------------------------------------ Preguntas frecuentes
export const PREGUNTAS = [
    {
        pregunta: '¿Qué pasa con el inventario si cancelo una venta?',
        respuesta: 'Los productos regresan al inventario y la venta deja de contar como ingreso. Si más tarde la reactivas, se vuelven a descontar (siempre que haya existencias).',
    },
    {
        pregunta: '¿Por qué no puedo cambiar directamente las existencias de un producto o materia prima?',
        respuesta: 'Para que siempre haya registro de por qué cambió el inventario. Las existencias suben con producción y compras, bajan con ventas, y se corrigen con un Conteo físico o con «Ajustar inventario» (materias primas).',
    },
    {
        pregunta: '¿Por qué el margen de un producto es distinto a mi utilidad?',
        respuesta: 'El margen del producto solo descuenta los ingredientes y la mano de obra de esa unidad. La utilidad operativa también descuenta los gastos de operación (alquiler, sueldos, luz...), por eso es menor.',
    },
    {
        pregunta: 'Subió el precio del cacao. ¿Cambian mis reportes de meses pasados?',
        respuesta: 'No. Cada venta guarda el costo de ese día. Los reportes de meses anteriores se mantienen; las ventas nuevas ya usan el costo actualizado.',
    },
    {
        pregunta: '¿Por qué el dashboard dice «Sin datos» en algunos indicadores?',
        respuesta: 'Porque todavía no hay información suficiente para calcularlos (por ejemplo, el crecimiento necesita ventas en el período anterior). Es mejor eso que mostrar un número engañoso.',
    },
    {
        pregunta: '¿Cómo registro que un cliente me devolvió un pedido?',
        respuesta: 'Cambia el estado de la venta a «Reembolsada» si le devolviste el dinero (queda registrado como un pago negativo) o a «Cancelada» si nunca se entregó ni se cobró. En ambos casos el inventario regresa.',
    },
    {
        pregunta: '¿Por qué mi utilidad sale negativa a principios de mes?',
        respuesta: 'Porque gastos como el alquiler se pagan el día 1 y las ventas del mes apenas empiezan a acumularse. Revísala al final del mes o con un período más largo.',
    },
    {
        pregunta: '¿Puedo vender más de lo que tengo en inventario?',
        respuesta: 'No. El sistema valida las existencias al guardar una venta o pedido. Las cotizaciones sí se pueden hacer sin existencias, pero al convertirlas se vuelve a validar.',
    },
    {
        pregunta: '¿Cómo cambio los datos de mi negocio que salen en el PDF?',
        respuesta: 'Se configuran en el archivo .env del sistema (EMPRESA_TELEFONO, EMPRESA_EMAIL, EMPRESA_DIRECCION, EMPRESA_NIT...). Pide a quien administra el sistema que los llene; los vacíos simplemente no se imprimen.',
    },
    {
        pregunta: '¿Por qué un cliente, producto o proveedor no se puede eliminar?',
        respuesta: 'Porque tiene historial (ventas, producciones, compras u órdenes) y borrarlo haría desaparecer esos registros. Si ya no lo usas, para productos déjalo sin existencias y para proveedores márcalo como inactivo.',
    },
];
