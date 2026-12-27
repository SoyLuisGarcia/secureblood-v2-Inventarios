<?php
// Vista de consulta de Kardex Inmutable (solo lectura)
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kardex Inmutable | SecureBlood</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Encabezado -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Kardex Inmutable</h1>
                <p class="text-sm text-slate-500 mt-1">Historial completo de movimientos de inventario (solo lectura).</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="javascript:history.back()" class="inline-flex items-center px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 transition">
                    Volver
                </a>
                <button type="button" id="btnLimpiar" class="inline-flex items-center px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 transition">
                    Limpiar filtros
                </button>
            </div>
        </div>

        <!-- Panel de filtros -->
        <form id="formFiltros" class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 mb-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4">
                <div>
                    <label for="fecha_inicio" class="block text-xs font-semibold text-slate-600 uppercase tracking-wide mb-1">Fecha inicio</label>
                    <input type="date" id="fecha_inicio" name="fecha_inicio" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                </div>
                <div>
                    <label for="fecha_fin" class="block text-xs font-semibold text-slate-600 uppercase tracking-wide mb-1">Fecha fin</label>
                    <input type="date" id="fecha_fin" name="fecha_fin" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                </div>
                <div>
                    <label for="unidad_id" class="block text-xs font-semibold text-slate-600 uppercase tracking-wide mb-1">ID Unidad</label>
                    <input type="number" id="unidad_id" name="unidad_id" min="1" placeholder="Ej. 1" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                </div>
                <div>
                    <label for="insumo_id" class="block text-xs font-semibold text-slate-600 uppercase tracking-wide mb-1">ID Insumo</label>
                    <input type="number" id="insumo_id" name="insumo_id" min="1" placeholder="Ej. 5" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                </div>
                <div>
                    <label for="tipo" class="block text-xs font-semibold text-slate-600 uppercase tracking-wide mb-1">Tipo</label>
                    <select id="tipo" name="tipo" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                        <option value="">Todos</option>
                        <option value="entrada">Entrada</option>
                        <option value="salida">Salida</option>
                        <option value="ajuste">Ajuste</option>
                        <option value="transferencia">Transferencia</option>
                    </select>
                </div>
                <div>
                    <label for="referencia_folio" class="block text-xs font-semibold text-slate-600 uppercase tracking-wide mb-1">Folio / Obs.</label>
                    <input type="text" id="referencia_folio" name="referencia_folio" placeholder="Buscar texto..." class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500">
                </div>
            </div>
            <div class="mt-4 flex justify-end">
                <button type="submit" class="inline-flex items-center px-5 py-2 text-sm font-medium text-white bg-teal-600 rounded-lg hover:bg-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500 transition">
                    Filtrar movimientos
                </button>
            </div>
        </form>

        <!-- Estado / Alerta -->
        <div id="alerta" class="hidden mb-4 rounded-lg border px-4 py-3 text-sm"></div>

        <!-- Tabla de resultados -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="px-5 py-3 border-b border-slate-200 flex items-center justify-between bg-slate-50">
                <span class="text-sm font-semibold text-slate-700">Movimientos registrados</span>
                <span id="contador" class="text-xs font-medium text-slate-500">0 registros</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-slate-600 uppercase text-xs font-semibold tracking-wider">
                        <tr>
                            <th class="px-4 py-3 text-left">ID</th>
                            <th class="px-4 py-3 text-left">Fecha</th>
                            <th class="px-4 py-3 text-left">Tipo</th>
                            <th class="px-4 py-3 text-left">Insumo</th>
                            <th class="px-4 py-3 text-left">Lote</th>
                            <th class="px-4 py-3 text-right">Cantidad</th>
                            <th class="px-4 py-3 text-left">Unidad</th>
                            <th class="px-4 py-3 text-left">Usuario</th>
                            <th class="px-4 py-3 text-left">Observaciones</th>
                        </tr>
                    </thead>
                    <tbody id="tablaBody" class="divide-y divide-slate-100 bg-white">
                        <tr>
                            <td colspan="9" class="px-4 py-8 text-center text-slate-400">Cargando movimientos...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        const form = document.getElementById('formFiltros');
        const btnLimpiar = document.getElementById('btnLimpiar');
        const tablaBody = document.getElementById('tablaBody');
        const contador = document.getElementById('contador');
        const alerta = document.getElementById('alerta');

        function badgeTipo(tipo) {
            const t = (tipo || '').toLowerCase();
            if (t === 'entrada') return 'bg-emerald-100 text-emerald-800';
            if (t === 'salida') return 'bg-rose-100 text-rose-800';
            if (t === 'transferencia') return 'bg-sky-100 text-sky-800';
            return 'bg-amber-100 text-amber-800';
        }

        function mostrarAlerta(mensaje, esError = true) {
            alerta.textContent = mensaje;
            alerta.className = esError
                ? 'mb-4 rounded-lg border border-rose-200 bg-rose-50 text-rose-700 px-4 py-3 text-sm'
                : 'mb-4 rounded-lg border border-teal-200 bg-teal-50 text-teal-700 px-4 py-3 text-sm';
        }

        function ocultarAlerta() {
            alerta.className = 'hidden';
            alerta.textContent = '';
        }

        async function cargarKardex() {
            ocultarAlerta();
            tablaBody.innerHTML = '<tr><td colspan="9" class="px-4 py-8 text-center text-slate-400">Cargando movimientos...</td></tr>';

            const params = new URLSearchParams();
            new FormData(form).forEach((value, key) => {
                if (value && value.toString().trim() !== '') {
                    params.append(key, value.toString().trim());
                }
            });

            const url = '../controllers/kardexController.php' + (params.toString() ? '?' + params.toString() : '');

            try {
                const res = await fetch(url);
                const json = await res.json();

                if (!res.ok) {
                    throw new Error(json.error || 'Error al consultar el Kardex.');
                }

                const rows = Array.isArray(json.data) ? json.data : [];
                contador.textContent = `${rows.length} registro${rows.length === 1 ? '' : 's'}`;

                if (rows.length === 0) {
                    tablaBody.innerHTML = '<tr><td colspan="9" class="px-4 py-8 text-center text-slate-400">No se encontraron movimientos con los filtros seleccionados.</td></tr>';
                    return;
                }

                tablaBody.innerHTML = rows.map(r => `
                    <tr class="hover:bg-slate-50 transition">
                        <td class="px-4 py-3 font-medium text-slate-700">${r.id ?? '-'}</td>
                        <td class="px-4 py-3 text-slate-600 whitespace-nowrap">${r.fecha ?? '-'}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold capitalize ${badgeTipo(r.tipo)}">
                                ${r.tipo ?? '-'}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-slate-800">${r.insumo_nombre ?? '-'}</td>
                        <td class="px-4 py-3 text-slate-600">${r.numero_lote ?? '-'}</td>
                        <td class="px-4 py-3 text-right font-semibold text-slate-900">${r.cantidad ?? 0}</td>
                        <td class="px-4 py-3 text-slate-600">${r.unidad_nombre ?? (r.unidad_id ? 'ID ' + r.unidad_id : '-')}</td>
                        <td class="px-4 py-3 text-slate-600">${r.usuario_nombre ?? '-'}</td>
                        <td class="px-4 py-3 text-slate-500 max-w-xs truncate" title="${(r.observaciones ?? '').replace(/"/g, '&quot;')}">${r.observaciones ?? '-'}</td>
                    </tr>
                `).join('');
            } catch (err) {
                contador.textContent = '0 registros';
                tablaBody.innerHTML = '<tr><td colspan="9" class="px-4 py-8 text-center text-rose-500">No se pudo cargar la información.</td></tr>';
                mostrarAlerta(err.message, true);
            }
        }

        form.addEventListener('submit', (e) => {
            e.preventDefault();
            cargarKardex();
        });

        btnLimpiar.addEventListener('click', () => {
            form.reset();
            cargarKardex();
        });

        cargarKardex();
    </script>
</body>
</html>