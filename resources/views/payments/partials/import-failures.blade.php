@php
    $importFailures = session('import_failures', []);
@endphp

@if (! empty($importFailures))
    <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4">
        <p class="text-sm font-semibold text-amber-900">Algunas filas no se importaron</p>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-amber-200 text-xs">
                <thead>
                    <tr class="text-left text-amber-800">
                        <th class="px-2 py-1.5 font-semibold">Fila</th>
                        <th class="px-2 py-1.5 font-semibold">Contrato</th>
                        <th class="px-2 py-1.5 font-semibold">Cliente</th>
                        <th class="px-2 py-1.5 font-semibold">Monto</th>
                        <th class="px-2 py-1.5 font-semibold">Error</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-amber-100">
                    @foreach ($importFailures as $failure)
                        <tr>
                            <td class="px-2 py-1.5 text-amber-900">{{ $failure['fila'] ?? '—' }}</td>
                            <td class="px-2 py-1.5 text-amber-900">{{ $failure['contrato_codigo'] ?? '—' }}</td>
                            <td class="px-2 py-1.5 text-amber-900">{{ $failure['cliente'] ?? '—' }}</td>
                            <td class="px-2 py-1.5 text-amber-900">{{ isset($failure['monto']) ? '$'.number_format((float) $failure['monto'], 2) : '—' }}</td>
                            <td class="px-2 py-1.5 text-amber-800">{{ implode(' ', $failure['errores'] ?? []) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
