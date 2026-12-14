@extends('layouts.app', ['title' => $import->exists ? 'Editar '.$import->code : 'Nueva importación'])

@use('App\Enums\ImportStatus')

@section('content')
    <x-page-header :title="$import->exists ? 'Editar '.$import->code : 'Nueva importación'"
                   subtitle="Datos generales. Los productos y los eventos de seguimiento se agregan después, en el detalle." />

    {{-- Ninguna clave foránea se escribe a mano: cliente, proveedor, transporte e incoterm son dropdowns --}}
    <x-panel as="form" method="POST" novalidate
             action="{{ $import->exists ? route('operator.imports.update', $import) : route('operator.imports.store') }}"
             class="grid grid-cols-1 gap-4 p-4 md:grid-cols-2">
        @csrf
        @if ($import->exists) @method('PUT') @endif

        <x-field name="client_id" label="Cliente (importador)" required>
            <x-input type="select" name="client_id">
                <option value="">Selecciona un cliente</option>
                @foreach ($clients as $client)
                    <option value="{{ $client->id }}" @selected(old('client_id', $import->client_id) == $client->id)>
                        {{ $client->company_name }} · RUC {{ $client->ruc }}
                    </option>
                @endforeach
            </x-input>
        </x-field>

        <x-field name="supplier_id" label="Proveedor del exterior" required>
            <x-input type="select" name="supplier_id">
                <option value="">Selecciona un proveedor</option>
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected(old('supplier_id', $import->supplier_id) == $supplier->id)>
                        {{ $supplier->name }} ({{ $supplier->country }})
                    </option>
                @endforeach
            </x-input>
        </x-field>

        <x-field name="transport_mode" label="Transporte" required>
            <x-input type="select" name="transport_mode">
                <option value="">Selecciona el transporte</option>
                @foreach ($transportModes as $mode)
                    <option value="{{ $mode->value }}" @selected(old('transport_mode', $import->transport_mode?->value) === $mode->value)>{{ $mode->label() }}</option>
                @endforeach
            </x-input>
        </x-field>

        <x-field name="incoterm" label="Incoterm" required hint="Quién paga el flete y el seguro en el trayecto.">
            <x-input type="select" name="incoterm">
                <option value="">Selecciona el incoterm</option>
                @foreach ($incoterms as $incoterm)
                    <option value="{{ $incoterm }}" @selected(old('incoterm', $import->incoterm) === $incoterm)>{{ $incoterm }}</option>
                @endforeach
            </x-input>
        </x-field>

        <x-field name="freight" label="Flete (USD)" required>
            <x-input name="freight" inputmode="decimal" class="font-mono" placeholder="800,00" value="{{ old('freight', $import->freight) }}" />
        </x-field>

        <x-field name="insurance" label="Seguro (USD)" required hint="Escribe 0 si no aplica.">
            <x-input name="insurance" inputmode="decimal" class="font-mono" placeholder="100,00" value="{{ old('insurance', $import->insurance) }}" />
        </x-field>

        <x-field name="local_costs" label="Gastos locales (USD)" hint="Opcional: bodegaje, transporte interno, agente.">
            <x-input name="local_costs" inputmode="decimal" class="font-mono" placeholder="0,00" value="{{ old('local_costs', $import->local_costs) }}" />
        </x-field>

        {{-- Después del embarque la fecha queda fija: con ella se mide el cumplimiento (ImportRequest la excluye) --}}
        @if (! $import->exists || $import->status === ImportStatus::Registrada)
            <x-field name="estimated_release_at" label="Liberación estimada" required
                     hint="Fecha en que la aduana debería liberar la carga. Con ella se mide el cumplimiento.">
                <x-input type="date" name="estimated_release_at" min="{{ today()->format('Y-m-d') }}"
                         value="{{ old('estimated_release_at', $import->estimated_release_at?->format('Y-m-d')) }}" />
            </x-field>
        @else
            <x-field name="estimated_release_at" label="Liberación estimada"
                     hint="Ya no se cambia: la carga fue embarcada y con esta fecha se mide el cumplimiento.">
                <x-input type="date" name="estimated_release_at" disabled value="{{ $import->estimated_release_at?->format('Y-m-d') }}" />
            </x-field>
        @endif

        <x-form-actions :cancel="$import->exists ? route('operator.imports.show', $import) : route('operator.imports.index')"
                        :submit="$import->exists ? 'Guardar cambios' : 'Registrar importación'" />
    </x-panel>
@endsection
