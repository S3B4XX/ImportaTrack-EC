@extends('layouts.app', ['title' => $import ? 'Rastreo '.$import->code : 'Rastreo de carga'])

@section('content')
    <x-page-header title="Rastreo de carga"
                   subtitle="Escribe el código de la importación para ver dónde está. No necesitas iniciar sesión." />

    {{-- GET: consultar no cambia nada; el resultado queda en la URL y se puede compartir --}}
    <x-panel as="form" method="GET" action="{{ route('tracking.show') }}" novalidate
             class="flex flex-col gap-3 p-4 sm:flex-row sm:items-start">
        <x-field name="codigo" label="Código de importación" hint="Ejemplo: IMP-2026-0001" class="sm:flex-1">
            <x-input name="codigo" value="{{ old('codigo', request('codigo')) }}" placeholder="IMP-2026-0001"
                     autocomplete="off" autocapitalize="characters" spellcheck="false" class="font-mono uppercase" />
        </x-field>
        <x-button class="sm:mt-6">Rastrear</x-button>
    </x-panel>

    @if ($import)
        {{-- Solo datos de seguimiento: ni montos, ni cliente, ni notas internas --}}
        <article class="mt-6 space-y-4" aria-labelledby="rastreo-titulo">
            <x-panel class="p-4">
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <hgroup>
                        <h2 id="rastreo-titulo" class="font-mono text-lg font-semibold">{{ $import->code }}</h2>
                        <p class="text-sm text-texto-suave">{{ $import->transport_mode->label() }} desde {{ $import->supplier->country }}</p>
                    </hgroup>
                    <x-status-badge :status="$import->status" />
                </header>

                <x-import-progress :status="$import->status" class="mt-4" />

                <dl class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-texto-suave">Embarque</dt>
                        <dd class="font-mono tabular-nums">{{ $import->shipped_at?->format('d/m/Y') ?? 'Pendiente' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-texto-suave">Liberación estimada</dt>
                        <dd class="font-mono tabular-nums">{{ $import->estimated_release_at?->format('d/m/Y') ?? '—' }}</dd>
                    </div>
                    <div>
                        @if ($import->isReleased())
                            <dt class="text-xs text-texto-suave">Liberada</dt>
                            <dd class="font-mono tabular-nums">{{ $import->released_at->format('d/m/Y') }}</dd>
                            <dd class="mt-1"><x-compliance-badge :compliance="$import->getCompliance()" /></dd>
                        @else
                            <dt class="text-xs text-texto-suave">Cumplimiento</dt>
                            <dd class="mt-1">
                                @if ($forecast)
                                    <x-forecast :forecast="$forecast" />
                                @else
                                    <span class="text-texto-suave">Se calcula al embarcar la carga</span>
                                @endif
                            </dd>
                        @endif
                    </div>
                </dl>
            </x-panel>

            <x-panel>
                <h3 class="border-b border-borde px-4 py-2 text-sm font-semibold text-primario">Recorrido</h3>
                {{-- Línea de tiempo: lo más reciente arriba. La raya vertical la dibuja el borde izquierdo de la lista --}}
                <ol class="mx-4 my-3 border-l-2 border-borde">
                    @foreach ($import->events->reverse() as $event)
                        <li class="relative pb-4 pl-5 last:pb-0">
                            <span @class([
                                'absolute top-1 -left-[7px] size-3 rounded-full border-2 border-superficie',
                                'bg-primario' => $loop->first,
                                'bg-slate-400' => ! $loop->first,
                            ]) aria-hidden="true"></span>
                            <p class="flex flex-wrap justify-between gap-x-3">
                                <span @class(['font-semibold text-primario' => $loop->first, 'font-medium' => ! $loop->first])>{{ $event->status->label() }}</span>
                                <time class="font-mono text-xs tabular-nums text-texto-suave" datetime="{{ $event->event_date->toIso8601String() }}">{{ $event->event_date->format('d/m/Y H:i') }}</time>
                            </p>
                            <p class="text-xs text-texto-suave">{{ $event->location }}</p>
                        </li>
                    @endforeach
                </ol>
            </x-panel>
        </article>
    @endif
@endsection
