{{-- Datos generales de la importación (lo comparten los tres roles). --}}
<x-panel class="self-start">
    <h2 class="border-b border-borde px-4 py-2 text-sm font-semibold text-primario">Datos generales</h2>
    <dl class="px-4 py-2 text-sm">
        <div class="flex justify-between gap-3 py-1"><dt class="text-texto-suave">Cliente</dt><dd class="text-right">{{ $import->client->company_name }}</dd></div>
        <div class="flex justify-between gap-3 py-1"><dt class="text-texto-suave">RUC</dt><dd class="font-mono tabular-nums">{{ $import->client->ruc }}</dd></div>
        <div class="flex justify-between gap-3 py-1"><dt class="text-texto-suave">Proveedor</dt><dd class="text-right">{{ $import->supplier->name }} ({{ $import->supplier->country }})</dd></div>
        <div class="flex justify-between gap-3 py-1"><dt class="text-texto-suave">Operador</dt><dd>{{ $import->operator->full_name }}</dd></div>
        <div class="flex justify-between gap-3 py-1"><dt class="text-texto-suave">Transporte</dt><dd>{{ $import->transport_mode->label() }} · {{ $import->incoterm }}</dd></div>
        <div class="flex justify-between gap-3 py-1"><dt class="text-texto-suave">Embarque</dt><dd class="font-mono tabular-nums">{{ $import->shipped_at?->format('d/m/Y') ?? '—' }}</dd></div>
        <div class="flex justify-between gap-3 py-1"><dt class="text-texto-suave">Liberación estimada</dt><dd class="font-mono tabular-nums">{{ $import->estimated_release_at?->format('d/m/Y') ?? '—' }}</dd></div>
        <div class="flex justify-between gap-3 py-1"><dt class="text-texto-suave">Liberación real</dt><dd class="font-mono tabular-nums">{{ $import->released_at?->format('d/m/Y') ?? '—' }}</dd></div>
    </dl>
</x-panel>
