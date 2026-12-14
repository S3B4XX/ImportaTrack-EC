@extends('layouts.app', ['title' => $import->code])

@use('App\Enums\ImportStatus')
@use('App\Support\Money')

@section('content')
    <x-page-header :title="$import->code" :subtitle="$import->client->company_name.' · '.$import->supplier->name.' ('.$import->supplier->country.')'">
        <x-slot:actions>
            @if ($import->acceptsChanges())
                <x-button variant="secundario" :href="route('operator.imports.edit', $import)">Editar datos</x-button>
            @endif
            @if ($import->status === ImportStatus::Registrada)
                <x-delete-button :action="route('operator.imports.destroy', $import)" :name="$import->code" />
            @endif
            <x-button variant="secundario" :href="route('operator.imports.index')">Volver al tablero</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-import-progress :status="$import->status" class="mb-5" />

    @include('imports._summary')

    {{-- Lo que hace el operador: mover la carga (eventos) y armar la liquidación (productos) --}}
    <div class="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">

        @if ($nextStatuses)
            {{-- El estado solo ofrece los posteriores al actual; TrackingEventRequest lo vuelve a comprobar --}}
            <x-panel as="form" method="POST" action="{{ route('operator.imports.events.store', $import) }}" novalidate
                     class="grid grid-cols-1 gap-4 self-start p-4" aria-labelledby="evento-titulo">
                @csrf
                <header>
                    <h2 id="evento-titulo" class="text-sm font-semibold text-primario">Registrar evento</h2>
                    <p class="mt-1 text-xs text-texto-suave">El evento mueve la carga al nuevo estado. Solo se puede avanzar.</p>
                </header>

                <x-field name="status" label="Nuevo estado" required>
                    <x-input type="select" name="status">
                        @foreach ($nextStatuses as $status)
                            <option value="{{ $status->value }}" @selected(old('status') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </x-input>
                </x-field>

                <x-field name="event_date" label="Fecha y hora" required hint="No puede ser futura ni anterior al último evento.">
                    <x-input type="datetime-local" name="event_date" max="{{ now()->format('Y-m-d\TH:i') }}"
                             value="{{ old('event_date', now()->format('Y-m-d\TH:i')) }}" />
                </x-field>

                <x-field name="location" label="Lugar" required>
                    <x-input name="location" value="{{ old('location') }}" placeholder="Puerto de Guayaquil" autocomplete="off" />
                </x-field>

                <x-field name="customs_channel" label="Canal de aforo" hint="Obligatorio cuando la carga entra En aforo.">
                    <x-input type="select" name="customs_channel">
                        <option value="">No aplica</option>
                        @foreach ($channels as $channel)
                            <option value="{{ $channel->value }}" @selected(old('customs_channel', $import->customs_channel?->value) === $channel->value)>{{ $channel->label() }}</option>
                        @endforeach
                    </x-input>
                </x-field>

                <x-field name="note" label="Nota" hint="Opcional. Máximo 300 caracteres.">
                    <x-input type="textarea" name="note" rows="2" maxlength="300">{{ old('note') }}</x-input>
                </x-field>

                <x-button>Registrar evento</x-button>
            </x-panel>
        @else
            <x-panel class="self-start p-4">
                <h2 class="text-sm font-semibold text-primario">Carga entregada</h2>
                <p class="mt-1 text-sm text-texto-suave">La importación completó su recorrido: ya no hay más estados.</p>
            </x-panel>
        @endif

        <x-panel class="self-start" aria-labelledby="productos-titulo">
            <h2 id="productos-titulo" class="border-b border-borde px-4 py-2 text-sm font-semibold text-primario">
                Productos ({{ $import->items->count() }})
            </h2>

            <ul class="px-4 text-sm">
                @forelse ($import->items as $item)
                    <li class="flex items-center justify-between gap-3 border-b border-borde py-2 last:border-0">
                        <span class="min-w-0">
                            <span class="block font-medium">{{ $item->description }} <span class="font-normal text-texto-suave">× {{ $item->quantity }}</span></span>
                            <span class="block font-mono text-xs text-texto-suave">
                                {{ $item->tariffItem->formatted_code }} · AV {{ Money::formatPercent($item->tariffItem->ad_valorem_rate) }} · {{ Money::format($item->unit_fob) }} c/u
                            </span>
                        </span>
                        @if ($import->acceptsChanges())
                            <x-delete-button :action="route('operator.imports.items.destroy', [$import, $item])" :name="$item->description" />
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-texto-suave">Aún no hay productos.</li>
                @endforelse
            </ul>

            @if ($import->acceptsChanges())
                <form method="POST" action="{{ route('operator.imports.items.store', $import) }}" novalidate
                      class="grid grid-cols-1 gap-4 border-t border-borde p-4">
                    @csrf
                    <h3 class="text-sm font-semibold">Agregar producto</h3>

                    <x-tariff-cascade :sections="$sections" :chapters="$chapters" :items="$items" />

                    <x-field name="description" label="Descripción" required>
                        <x-input name="description" value="{{ old('description') }}" placeholder="Servidores de rack 2U" />
                    </x-field>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-field name="quantity" label="Cantidad" required>
                            <x-input name="quantity" inputmode="numeric" value="{{ old('quantity') }}" placeholder="10" />
                        </x-field>
                        <x-field name="unit_fob" label="FOB unitario (USD)" required>
                            <x-input name="unit_fob" inputmode="decimal" class="font-mono" value="{{ old('unit_fob') }}" placeholder="800,00" />
                        </x-field>
                    </div>

                    <x-button>Agregar producto</x-button>
                </form>
            @else
                <p class="border-t border-borde px-4 py-3 text-xs text-texto-suave">
                    La carga ya fue liberada: la liquidación está cerrada y los productos ya no cambian.
                </p>
            @endif
        </x-panel>
    </div>

    @if ($import->items->isEmpty())
        <x-panel class="mt-6 p-5">
            <h2 class="text-base font-semibold text-primario">Liquidación de importación</h2>
            <p class="mt-1 text-sm text-texto-suave">Agrega el primer producto y aquí aparecerá la liquidación completa.</p>
        </x-panel>
    @else
        @include('imports._liquidation')
    @endif

    <div class="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
        @include('imports._details')
        @include('imports._events')
    </div>
@endsection
