import { ref, computed, watch } from 'vue';

/**
 * Ordenamiento y paginación para las tablas de los módulos.
 *
 * - `columnas`: { clave: (fila) => valor } para ordenar por campos anidados (cliente.nombre).
 * - Ordena números como números (antes "100.00" quedaba antes que "9.00").
 * - Vuelve a la página 1 cuando cambian los filtros y nunca muestra "Página 1 de 0".
 */
export function useTabla(filas, { columnas = {}, orden = 'nombre', direccion = 'asc', porPagina = 10 } = {}) {
    const sortColumn = ref(orden);
    const sortDirection = ref(direccion);
    const currentPage = ref(1);
    const itemsPerPage = ref(porPagina);

    const valor = (fila, columna) => (columnas[columna] ? columnas[columna](fila) : fila[columna]);

    const comparar = (a, b) => {
        if (a == null || a === '') return 1;
        if (b == null || b === '') return -1;
        const na = Number(a);
        const nb = Number(b);
        if (!Number.isNaN(na) && !Number.isNaN(nb)) return na - nb;
        return String(a).localeCompare(String(b), 'es', { sensitivity: 'base' });
    };

    const ordenadas = computed(() => {
        const mod = sortDirection.value === 'asc' ? 1 : -1;
        // Copia para no reordenar el arreglo de props en sitio.
        return [...filas.value].sort((a, b) => comparar(valor(a, sortColumn.value), valor(b, sortColumn.value)) * mod);
    });

    const totalPages = computed(() => Math.max(1, Math.ceil(ordenadas.value.length / itemsPerPage.value)));

    const paginadas = computed(() => {
        const inicio = (currentPage.value - 1) * itemsPerPage.value;
        return ordenadas.value.slice(inicio, inicio + itemsPerPage.value);
    });

    watch(() => filas.value.length, () => {
        if (currentPage.value > totalPages.value) currentPage.value = totalPages.value;
    });

    const changeSort = (columna) => {
        if (sortColumn.value === columna) {
            sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
        } else {
            sortColumn.value = columna;
            sortDirection.value = 'asc';
        }
    };

    const irAPagina = (pagina) => {
        currentPage.value = Math.min(Math.max(1, pagina), totalPages.value);
    };

    const reiniciarPagina = () => {
        currentPage.value = 1;
    };

    return { sortColumn, sortDirection, currentPage, itemsPerPage, totalPages, ordenadas, paginadas, changeSort, irAPagina, reiniciarPagina };
}
