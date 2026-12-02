<?php

/**
 * Datos del negocio que se imprimen en las cotizaciones y comprobantes en PDF.
 * Se configuran en el archivo .env (los vacíos simplemente no se muestran).
 */
return [
    'nombre' => env('EMPRESA_NOMBRE', 'Doña Alicia'),
    'lema' => env('EMPRESA_LEMA', 'Chocolate & Granola'),
    'telefono' => env('EMPRESA_TELEFONO'),
    'whatsapp' => env('EMPRESA_WHATSAPP'),
    'email' => env('EMPRESA_EMAIL'),
    'direccion' => env('EMPRESA_DIRECCION'),
    'nit' => env('EMPRESA_NIT'),
    'sitio_web' => env('EMPRESA_SITIO_WEB'),

    // Condiciones al pie de la cotización, una por línea. Se pueden cambiar en .env separándolas con "|".
    'condiciones' => array_filter(array_map('trim', explode('|', (string) env(
        'EMPRESA_CONDICIONES',
        'Precios expresados en quetzales (Q).|Productos sujetos a disponibilidad al momento de confirmar el pedido.|'
        . 'Productos artesanales: consumir antes de la fecha de vencimiento indicada en el empaque.'
    )))),

    'mensaje_final' => env('EMPRESA_MENSAJE_FINAL', '¡Gracias por su preferencia!'),
];
