@extends('layouts.app', ['title' => $import->code])

@section('content')
    <x-page-header :title="$import->code" :subtitle="$import->client->company_name.' · '.$import->supplier->name.' ('.$import->supplier->country.')'">
        <x-slot:actions>
            <x-button variant="secundario" :href="route('admin.imports.index')">Volver al listado</x-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Las mismas piezas que ven el Operador y el Cliente (resources/views/imports/) --}}
    @include('imports._summary')
    @include('imports._liquidation')

    {{-- Bloques: una columna en móvil, dos con md: en escritorio --}}
    <div class="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
        @include('imports._details')
        @include('imports._events')
    </div>
@endsection
