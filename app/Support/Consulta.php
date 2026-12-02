<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Lectura segura de los parámetros de un listado con búsqueda, filtros, orden y paginación en el servidor.
 * Todo valor desconocido se descarta: el orden solo puede ser una columna permitida y las fechas deben ser válidas.
 */
class Consulta
{
    public const POR_PAGINA = 15;
    public const LIMITE_EXPORTAR = 20000;

    public static function texto(Request $r, string $clave): string
    {
        return trim((string) $r->input($clave, ''));
    }

    /** Fecha 'YYYY-MM-DD' válida o cadena vacía. */
    public static function fecha(Request $r, string $clave): string
    {
        $v = (string) $r->input($clave, '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : '';
    }

    /** Valor entre los permitidos o cadena vacía. */
    public static function opcion(Request $r, string $clave, array $permitidos): string
    {
        $v = (string) $r->input($clave, '');

        return in_array($v, $permitidos, true) ? $v : '';
    }

    /** Identificador numérico positivo o cadena vacía. */
    public static function id(Request $r, string $clave): int|string
    {
        $v = $r->input($clave);

        return is_numeric($v) && (int) $v > 0 ? (int) $v : '';
    }

    public static function orden(Request $r, array $ordenables, string $porDefecto): string
    {
        $v = (string) $r->input('orden', '');

        return in_array($v, $ordenables, true) ? $v : $porDefecto;
    }

    public static function direccion(Request $r, string $porDefecto = 'desc'): string
    {
        $v = strtolower((string) $r->input('dir', $porDefecto));

        return $v === 'asc' ? 'asc' : 'desc';
    }

    /** Escapa % _ \ para usar el texto del usuario dentro de un LIKE. */
    public static function like(string $texto): string
    {
        return '%' . addcslashes($texto, '%_\\') . '%';
    }
}
