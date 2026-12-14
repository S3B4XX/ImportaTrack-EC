{{--
    Resumen de una importación (lo comparten Administrador, Operador y Cliente).
    Es una lista de definiciones (<dl>: dato → valor), no cuatro tarjetas sueltas.
    gap-px sobre fondo "borde" deja ver líneas de 1 px entre las celdas.
--}}
<dl class="grid grid-cols-2 gap-px overflow-hidden rounded-md border border-borde bg-borde md:grid-cols-4">
    <div class="bg-superficie p-3">
        <dt class="text-xs text-texto-suave">Estado</dt>
        <dd class="mt-1"><x-status-badge :status="$import->status" /></dd>
        @if ($import->customs_channel)
            <dd class="mt-1 text-xs text-texto-suave">Aforo {{ mb_strtolower($import->customs_channel->label()) }}</dd>
        @endif
    </div>
    <div class="bg-superficie p-3">
        <dt class="text-xs text-texto-suave">Valor FOB</dt>
        <dd class="mt-1 text-lg font-semibold"><x-cifra :value="$totals['fob']" /></dd>
    </div>
    <div class="bg-superficie p-3">
        <dt class="text-xs text-texto-suave">Costo total puesto en bodega</dt>
        <dd class="mt-1 text-lg font-semibold"><x-cifra :value="$totals['total']" /></dd>
        <dd class="text-xs text-texto-suave">{{ number_format($totals['over_fob'] * 100, 1, ',', '') }}% sobre el FOB</dd>
    </div>
    <div class="bg-superficie p-3">
        <dt class="text-xs text-texto-suave">Cumplimiento</dt>
        @if ($compliance)
            <dd class="mt-1"><x-compliance-badge :compliance="$compliance" /></dd>
            <dd class="mt-1 text-xs text-texto-suave">Desviación {{ number_format($deviation * 100, 1, ',', '') }}%</dd>
        @elseif ($forecast)
            {{-- Alerta temprana: todavía no se libera, pero el historial ya anticipa el semáforo --}}
            <dd class="mt-1"><x-forecast :forecast="$forecast" /></dd>
        @else
            <dd class="mt-1"><x-compliance-badge :compliance="null" /></dd>
            <dd class="mt-1 text-xs text-texto-suave">Se pronostica al embarcar la carga</dd>
        @endif
    </div>
</dl>
