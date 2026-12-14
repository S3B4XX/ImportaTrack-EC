@extends('layouts.app', ['title' => 'Mis importaciones'])

@use('App\Support\Money')

@section('content')
    <x-page-header title="Mis importaciones"
                   subtitle="Dónde está cada carga, cuánto te cuesta puesta en bodega y si llegará a tiempo.">
        <x-slot:actions>
            <x-button variant="secundario" :href="route('simulator.create')">Simular una importación</x-button>
        </x-slot:actions>
    </x-page-header>

    @if ($imports->isEmpty())
        <x-panel class="p-5">
            <p class="font-medium">Todavía no tienes importaciones registradas.</p>
            <p class="mt-1 text-sm text-texto-suave">Cuando la agencia registre una, la verás aquí con su liquidación.</p>
        </x-panel>
    @else
        {{-- MÓVIL: una tarjeta por importación --}}
        <ul class="space-y-3 md:hidden">
            @foreach ($imports as $import)
                <li>
                    <x-panel as="article" class="p-3">
                        <header class="flex items-start justify-between gap-3">
                            <h2 class="font-mono font-semibold">{{ $import->code }}</h2>
                            <x-status-badge :status="$import->status" />
                        </header>
                        <p class="text-xs text-texto-suave">{{ $import->supplier->name }} · {{ $import->transport_mode->label() }}</p>
                        <p class="mt-2 text-sm">Costo en bodega <x-cifra :value="$costs[$import->id]" class="font-semibold" /></p>
                        <p class="mt-2">
                            @if ($import->isReleased())
                                <x-compliance-badge :compliance="$import->getCompliance()" />
                            @else
                                <x-forecast :forecast="$forecasts[$import->id]" />
                            @endif
                        </p>
                        <x-button variant="secundario" :href="route('client.imports.show', $import)" class="mt-3 w-full">Ver detalle</x-button>
                    </x-panel>
                </li>
            @endforeach
        </ul>

        {{-- ESCRITORIO: tabla --}}
        <div class="hidden md:block">
            <x-table caption="Mis importaciones">
                <thead>
                <tr>
                    <th scope="col">Código</th>
                    <th scope="col">Proveedor</th>
                    <th scope="col">Transporte</th>
                    <th scope="col">Estado</th>
                    <th scope="col" class="num">Costo en bodega</th>
                    <th scope="col">Cumplimiento</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($imports as $import)
                    <tr>
                        <td><a href="{{ route('client.imports.show', $import) }}" class="font-mono font-medium text-primario underline">{{ $import->code }}</a></td>
                        <td>{{ $import->supplier->name }} <span class="text-texto-suave">({{ $import->supplier->country }})</span></td>
                        <td>{{ $import->transport_mode->label() }}</td>
                        <td><x-status-badge :status="$import->status" /></td>
                        <td class="num">{{ Money::format($costs[$import->id]) }}</td>
                        <td>
                            @if ($import->isReleased())
                                <x-compliance-badge :compliance="$import->getCompliance()" />
                            @elseif ($forecasts[$import->id])
                                <x-forecast :forecast="$forecasts[$import->id]" />
                            @else
                                <span class="text-xs text-texto-suave">Se pronostica al embarcar</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </x-table>
        </div>
    @endif
@endsection
