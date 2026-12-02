<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ExportarMenu from '@/Components/ExportarMenu.vue';
import { SECCIONES, GUIAS, PREGUNTAS } from '@/data/glosario';

const busqueda = ref('');
const activa = ref('');

const norm = (s) => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
const palabras = computed(() => norm(busqueda.value).split(/\s+/).filter(Boolean));
// Un texto coincide si contiene TODAS las palabras buscadas (en cualquier parte del término).
const coincide = (...textos) => {
    if (!palabras.value.length) return true;
    const pajar = norm(textos.flat().join(' '));
    return palabras.value.every((p) => pajar.includes(p));
};

const secciones = computed(() =>
    SECCIONES.map((s) => ({
        ...s,
        terminos: s.terminos.filter((t) => coincide(s.titulo, t.termino, t.definicion, t.puntos ?? [], t.formula, t.ejemplo, t.ojo)),
    })).filter((s) => s.terminos.length)
);
const guias = computed(() => GUIAS.filter((g) => coincide(g.titulo, g.pasos)));
const preguntas = computed(() => PREGUNTAS.filter((p) => coincide(p.pregunta, p.respuesta)));

const totalTerminos = SECCIONES.reduce((s, x) => s + x.terminos.length, 0);
const resultados = computed(() => secciones.value.reduce((s, x) => s + x.terminos.length, 0) + guias.value.length + preguntas.value.length);

const indice = computed(() => [
    ...secciones.value.map((s) => ({ id: s.id, titulo: s.titulo, icono: s.icono, cantidad: s.terminos.length })),
    ...(guias.value.length ? [{ id: 'guias', titulo: 'Guías paso a paso', icono: '👣', cantidad: guias.value.length }] : []),
    ...(preguntas.value.length ? [{ id: 'preguntas', titulo: 'Preguntas frecuentes', icono: '❓', cantidad: preguntas.value.length }] : []),
]);

// ---- Resaltar en el índice la sección que se está leyendo ----
let observador = null;
const observar = () => {
    observador?.disconnect();
    observador = new IntersectionObserver((entradas) => {
        const visible = entradas.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
        if (visible) activa.value = visible.target.id;
    }, { rootMargin: '-90px 0px -65% 0px' });
    document.querySelectorAll('[data-seccion]').forEach((el) => observador.observe(el));
};

onMounted(async () => {
    await nextTick();
    observar();
    if (location.hash) document.getElementById(decodeURIComponent(location.hash.slice(1)))?.scrollIntoView();
});
onBeforeUnmount(() => observador?.disconnect());

const alBuscar = async () => {
    await nextTick();
    observar();
};

// ---- Exportar el glosario completo (Excel o PDF) ----
const textoTermino = (t) => [t.definicion, ...(t.puntos ?? []).map((p) => `• ${p}`)].join('\n');
const textoExtra = (t) => [t.formula && `Cómo se calcula: ${t.formula}`, t.ejemplo && `Ejemplo: ${t.ejemplo}`, t.ojo && `Importante: ${t.ojo}`].filter(Boolean).join('\n');

const hojas = () => [
    ...SECCIONES.map((s) => ({
        nombre: s.titulo.replace(/[\\/?*[\]:]/g, '').slice(0, 31),
        titulo: `Glosario · ${s.titulo}`,
        subtitulo: s.resumen,
        sinFiltro: true,
        columnas: [
            { clave: 'termino', titulo: 'Término', ancho: 28 },
            { clave: 'significado', titulo: 'Qué significa', ancho: 62 },
            { clave: 'extra', titulo: 'Cómo se calcula · Ejemplo · Importante', ancho: 55 },
        ],
        filas: s.terminos.map((t) => ({ termino: t.termino, significado: textoTermino(t), extra: textoExtra(t) })),
    })),
    {
        nombre: 'Guías paso a paso',
        titulo: 'Glosario · Guías paso a paso',
        sinFiltro: true,
        columnas: [
            { clave: 'guia', titulo: 'Guía', ancho: 36, agrupar: true },
            { clave: 'paso', titulo: 'Paso', formato: 'entero', ancho: 8, alinear: 'center' },
            { clave: 'instruccion', titulo: 'Qué hacer', ancho: 80 },
        ],
        filas: GUIAS.flatMap((g) => g.pasos.map((p, i) => ({ guia: g.titulo, paso: i + 1, instruccion: p }))),
    },
    {
        nombre: 'Preguntas frecuentes',
        titulo: 'Glosario · Preguntas frecuentes',
        sinFiltro: true,
        columnas: [
            { clave: 'pregunta', titulo: 'Pregunta', ancho: 45 },
            { clave: 'respuesta', titulo: 'Respuesta', ancho: 90 },
        ],
        filas: PREGUNTAS.map((p) => ({ pregunta: p.pregunta, respuesta: p.respuesta })),
    },
];
</script>

<template>
    <AppLayout title="Glosario">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Glosario y ayuda</h2>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <!-- Presentación y buscador -->
                <div class="bg-white shadow sm:rounded-lg p-6 mb-6">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="max-w-2xl">
                            <h3 class="text-lg font-semibold text-gray-900">¿Qué significa cada cosa?</h3>
                            <p class="mt-1 text-sm text-gray-600">
                                Aquí se explica, en palabras sencillas, cada pantalla del sistema, cada indicador y cada término
                                ({{ totalTerminos }} explicados), con la fórmula y un ejemplo cuando hay un cálculo.
                                Busca una palabra o recorre las secciones del índice.
                            </p>
                        </div>
                        <ExportarMenu :hojas="hojas" archivo="glosario" etiqueta="Descargar" />
                    </div>

                    <div class="mt-4 relative">
                        <input v-model="busqueda" @input="alBuscar" type="search" placeholder="Busca un término: margen, abono, lote, cotización, utilidad..."
                            class="w-full border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 rounded-md shadow-sm pl-4 pr-10" />
                        <button v-if="busqueda" type="button" @click="busqueda = ''; alBuscar()" class="absolute right-3 top-2.5 text-gray-400 hover:text-gray-700" title="Borrar búsqueda">✕</button>
                    </div>
                    <p v-if="busqueda" class="mt-2 text-sm text-gray-500">
                        {{ resultados }} resultado(s) para «{{ busqueda }}».
                    </p>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
                    <!-- Índice -->
                    <aside class="lg:col-span-1">
                        <nav class="bg-white shadow sm:rounded-lg p-4 lg:sticky lg:top-4 max-h-[calc(100vh-2rem)] overflow-y-auto" aria-label="Índice del glosario">
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400 mb-2">Secciones</p>
                            <ul class="space-y-0.5 text-sm">
                                <li v-for="i in indice" :key="i.id">
                                    <a :href="`#${i.id}`" class="flex items-center justify-between gap-2 rounded-md px-2 py-1.5 hover:bg-gray-100"
                                        :class="activa === i.id ? 'bg-indigo-50 text-indigo-800 font-medium' : 'text-gray-700'">
                                        <span><span class="mr-1.5">{{ i.icono }}</span>{{ i.titulo }}</span>
                                        <span class="text-xs text-gray-400">{{ i.cantidad }}</span>
                                    </a>
                                </li>
                            </ul>
                            <p v-if="!indice.length" class="text-sm text-gray-500">Sin coincidencias.</p>
                        </nav>
                    </aside>

                    <!-- Contenido -->
                    <div class="lg:col-span-3 space-y-6">
                        <p v-if="!resultados" class="bg-white shadow sm:rounded-lg p-8 text-center text-gray-500">
                            No encontramos «{{ busqueda }}». Prueba con otra palabra o revisa el índice.
                        </p>

                        <section v-for="s in secciones" :id="s.id" :key="s.id" data-seccion class="bg-white shadow sm:rounded-lg scroll-mt-4">
                            <header class="px-6 pt-6 pb-4 border-b border-gray-100 flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h3 class="text-lg font-semibold text-gray-900"><span class="mr-2">{{ s.icono }}</span>{{ s.titulo }}</h3>
                                    <p class="text-sm text-gray-500">{{ s.resumen }}</p>
                                </div>
                                <Link :href="route(s.ruta)" class="text-sm text-indigo-600 hover:text-indigo-800 whitespace-nowrap">Ir a esta pantalla →</Link>
                            </header>

                            <div class="divide-y divide-gray-100">
                                <article v-for="t in s.terminos" :id="t.id" :key="t.id" class="px-6 py-5 scroll-mt-4">
                                    <h4 class="font-semibold text-gray-900">{{ t.termino }}</h4>
                                    <p class="mt-1 text-sm text-gray-700 leading-relaxed">{{ t.definicion }}</p>

                                    <ul v-if="t.puntos?.length" class="mt-2 space-y-1 text-sm text-gray-700">
                                        <li v-for="(p, i) in t.puntos" :key="i" class="flex gap-2">
                                            <span class="text-gray-400 select-none">•</span><span class="leading-relaxed">{{ p }}</span>
                                        </li>
                                    </ul>

                                    <div v-if="t.formula" class="mt-3 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm">
                                        <span class="block text-xs font-semibold uppercase tracking-wider text-amber-700">Cómo se calcula</span>
                                        <span class="text-amber-950">{{ t.formula }}</span>
                                    </div>

                                    <div v-if="t.ejemplo" class="mt-2 rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-sm">
                                        <span class="block text-xs font-semibold uppercase tracking-wider text-sky-700">Ejemplo</span>
                                        <span class="text-sky-950">{{ t.ejemplo }}</span>
                                    </div>

                                    <div v-if="t.ojo" class="mt-2 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm">
                                        <span class="block text-xs font-semibold uppercase tracking-wider text-rose-700">Importante</span>
                                        <span class="text-rose-950">{{ t.ojo }}</span>
                                    </div>
                                </article>
                            </div>
                        </section>

                        <!-- Guías paso a paso -->
                        <section v-if="guias.length" id="guias" data-seccion class="bg-white shadow sm:rounded-lg scroll-mt-4">
                            <header class="px-6 pt-6 pb-4 border-b border-gray-100">
                                <h3 class="text-lg font-semibold text-gray-900"><span class="mr-2">👣</span>Guías paso a paso</h3>
                                <p class="text-sm text-gray-500">Las tareas más comunes, explicadas en orden.</p>
                            </header>
                            <div class="divide-y divide-gray-100">
                                <article v-for="g in guias" :id="g.id" :key="g.id" class="px-6 py-5 scroll-mt-4">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <h4 class="font-semibold text-gray-900">{{ g.titulo }}</h4>
                                        <Link :href="route(g.ruta)" class="text-sm text-indigo-600 hover:text-indigo-800">Ir a la pantalla →</Link>
                                    </div>
                                    <ol class="mt-3 space-y-2 text-sm text-gray-700">
                                        <li v-for="(paso, i) in g.pasos" :key="i" class="flex gap-3">
                                            <span class="flex-none h-6 w-6 rounded-full bg-gray-800 text-white text-xs flex items-center justify-center">{{ i + 1 }}</span>
                                            <span class="leading-relaxed pt-0.5">{{ paso }}</span>
                                        </li>
                                    </ol>
                                </article>
                            </div>
                        </section>

                        <!-- Preguntas frecuentes -->
                        <section v-if="preguntas.length" id="preguntas" data-seccion class="bg-white shadow sm:rounded-lg scroll-mt-4">
                            <header class="px-6 pt-6 pb-4 border-b border-gray-100">
                                <h3 class="text-lg font-semibold text-gray-900"><span class="mr-2">❓</span>Preguntas frecuentes</h3>
                            </header>
                            <div class="divide-y divide-gray-100">
                                <article v-for="(p, i) in preguntas" :key="i" class="px-6 py-5">
                                    <h4 class="font-semibold text-gray-900">{{ p.pregunta }}</h4>
                                    <p class="mt-1 text-sm text-gray-700 leading-relaxed">{{ p.respuesta }}</p>
                                </article>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
