@extends('layouts.app', ['title' => $import->code])

@section('content')
    <x-page-header :title="$import->code" :subtitle="$import->supplier->name.' ('.$import->supplier->country.') · '.$import->transport_mode->label()">
        <x-slot:actions>
            {{-- El rastreo público se puede compartir con quien espera la carga (sin montos ni datos del cliente) --}}
            <x-button variant="secundario" :href="route('tracking.show', ['codigo' => $import->code])">Rastreo para compartir</x-button>
            <x-button variant="secundario" :href="route('client.imports.index')">Volver</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-import-progress :status="$import->status" class="mb-5" />

    {{-- Las mismas piezas que ven el Administrador y el Operador (resources/views/imports/) --}}
    @include('imports._summary')
    @include('imports._liquidation')

    <div class="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
        @include('imports._details')
        @include('imports._events')
    </div>
@endsection
