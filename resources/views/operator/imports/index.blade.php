@extends('layouts.app', ['title' => 'Tablero de importaciones'])

@section('content')
    <x-page-header title="Tablero de importaciones"
                   subtitle="Tus importaciones por etapa. Registra un evento en cada una para moverla a la siguiente.">
        <x-slot:actions>
            <x-button :href="route('operator.imports.create')">Nueva importación</x-button>
        </x-slot:actions>
    </x-page-header>

    {{--
        Tablero por etapas. Mobile First: en el celular las etapas van una debajo de otra,
        desde md: dos por fila y desde lg: las cuatro lado a lado.
        Cada etapa es una <section> con su <h2>, y sus cargas son una lista (<ul>).
    --}}
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
        @foreach ($columns as $phase => $imports)
            <section aria-labelledby="etapa-{{ $loop->index }}" class="self-start rounded-md border border-borde bg-fondo">
                <header class="flex items-center justify-between border-b border-borde px-3 py-2">
                    <h2 id="etapa-{{ $loop->index }}" class="text-sm font-semibold text-primario">{{ $phase }}</h2>
                    <span class="text-xs text-texto-suave">{{ $imports->count() }} {{ $imports->count() === 1 ? 'carga' : 'cargas' }}</span>
                </header>

                <ul class="space-y-2 p-2">
                    @forelse ($imports as $import)
                        <li>
                            <a href="{{ route('operator.imports.show', $import) }}"
                               class="block rounded-md border border-borde bg-superficie p-3 hover:border-primario focus:outline-none focus-visible:ring-2 focus-visible:ring-primario">
                                <span class="flex items-start justify-between gap-2">
                                    <span class="font-mono text-sm font-semibold">{{ $import->code }}</span>
                                    <x-status-badge :status="$import->status" />
                                </span>
                                <span class="mt-1 block truncate text-sm">{{ $import->client->company_name }}</span>
                                <span class="block text-xs text-texto-suave">{{ $import->transport_mode->label() }} desde {{ $import->supplier->country }}</span>
                                <span class="mt-1 block text-xs text-texto-suave">FOB <x-cifra :value="$import->totalFob()" class="text-texto" /></span>

                                {{-- Semáforo real si ya se liberó; si no, la alerta temprana --}}
                                <span class="mt-2 block">
                                    @if ($import->isReleased())
                                        <x-compliance-badge :compliance="$import->getCompliance()" />
                                    @elseif ($forecasts[$import->id])
                                        <x-forecast :forecast="$forecasts[$import->id]" />
                                    @else
                                        <span class="text-xs text-texto-suave">Liberación estimada {{ $import->estimated_release_at?->format('d/m/Y') ?? '—' }}</span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @empty
                        <li class="px-2 py-6 text-center text-xs text-texto-suave">Sin cargas en esta etapa.</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>
@endsection
