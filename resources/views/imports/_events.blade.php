{{-- Historial de eventos. Lista ordenada (<ol>): los eventos tienen una secuencia en el tiempo. --}}
<x-panel class="self-start">
    <h2 class="border-b border-borde px-4 py-2 text-sm font-semibold text-primario">Historial de eventos</h2>
    <ol class="px-4 text-sm">
        @forelse ($import->events as $event)
            <li class="border-b border-borde py-2 last:border-0">
                <p class="flex flex-wrap justify-between gap-x-3">
                    <span class="font-medium">{{ $event->status->label() }}</span>
                    <time class="font-mono text-xs tabular-nums text-texto-suave" datetime="{{ $event->event_date->toIso8601String() }}">{{ $event->event_date->format('d/m/Y H:i') }}</time>
                </p>
                <p class="text-xs text-texto-suave">{{ $event->location }} · por {{ $event->user->full_name }}</p>
                @if ($event->note)
                    <p class="mt-1 text-xs">{{ $event->note }}</p>
                @endif
            </li>
        @empty
            <li class="py-3 text-texto-suave">Sin eventos registrados.</li>
        @endforelse
    </ol>
</x-panel>
