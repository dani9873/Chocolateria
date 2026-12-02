import { reactive, ref, computed, watch, onBeforeUnmount } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';

/**
 * Listado con búsqueda, filtros, orden y paginación en el servidor.
 *
 * Cada cambio visita la misma ruta con los parámetros en la URL (Inertia, solo se recargan las propiedades
 * indicadas en `only`), así que la página es compartible y funciona con el botón «Atrás».
 *
 * - `paginador`: función que devuelve el paginador de Laravel ({ data, current_page, last_page, total }).
 * - `consulta`: función que devuelve los parámetros que el servidor aceptó (search, filtros, orden, dir, page).
 * - `claves`: filtros que recargan al instante (los selectores y fechas); `search` espera a que dejes de escribir.
 *
 * Devuelve `f` (filtros editables con v-model) y un objeto `tabla` con la misma forma que useTabla,
 * para que las plantillas existentes sigan funcionando.
 */
export function useListadoServidor({ ruta, paginador, consulta, claves = [], only = [], rutaExportar = null, porDefecto = { orden: 'fecha', dir: 'desc' } }) {
    const f = reactive({ ...consulta() });
    let temporizador = null;

    const parametros = () => Object.fromEntries(
        Object.entries(f).filter(([, v]) => v !== '' && v !== null && v !== undefined && v !== false)
    );

    const visitar = () => router.get(route(ruta), parametros(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['consulta', ...only],
    });

    // La búsqueda espera 350 ms después de la última tecla.
    watch(() => f.search, () => {
        clearTimeout(temporizador);
        temporizador = setTimeout(() => { f.page = 1; visitar(); }, 350);
    });

    // Los demás filtros recargan de inmediato y vuelven a la primera página.
    watch(() => claves.map((k) => f[k]), () => {
        f.page = 1;
        visitar();
    });

    onBeforeUnmount(() => clearTimeout(temporizador));

    // Si al borrar el último registro de una página esta queda vacía, retrocede a la última página con datos.
    watch(() => paginador().data.length, (n) => {
        const p = paginador();
        if (n === 0 && p.current_page > 1) {
            f.page = p.last_page || 1;
            visitar();
        }
    });

    const changeSort = (columna) => {
        if (f.orden === columna) {
            f.dir = f.dir === 'asc' ? 'desc' : 'asc';
        } else {
            f.orden = columna;
            f.dir = 'asc';
        }
        f.page = 1;
        visitar();
    };

    const irAPagina = (pagina) => {
        f.page = Math.min(Math.max(1, pagina), paginador().last_page || 1);
        visitar();
    };

    const limpiar = () => {
        Object.keys(f).forEach((k) => {
            if (k === 'orden') f[k] = porDefecto.orden;
            else if (k === 'dir') f[k] = porDefecto.dir;
            else if (k === 'page') f[k] = 1;
            else f[k] = typeof f[k] === 'boolean' ? false : '';
        });
    };

    /** Todas las filas que cumplen los filtros actuales (sin paginar), para exportar. */
    const todasLasFilas = async () => {
        const { page, ...resto } = parametros();
        return (await axios.get(route(rutaExportar), { params: resto })).data;
    };

    const tabla = {
        sortColumn: computed(() => f.orden),
        sortDirection: computed(() => f.dir),
        currentPage: computed(() => paginador().current_page),
        totalPages: computed(() => paginador().last_page || 1),
        paginadas: computed(() => paginador().data),
        changeSort,
        irAPagina,
        reiniciarPagina: () => {},
    };

    const filtrosActivos = computed(() => Object.entries(f).some(([k, v]) => !['orden', 'dir', 'page'].includes(k) && v !== '' && v !== false && v !== null));

    return { f, tabla, todasLasFilas, limpiar, filtrosActivos, registros: computed(() => paginador().total) };
}
