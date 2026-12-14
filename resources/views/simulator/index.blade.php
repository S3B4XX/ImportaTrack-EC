@extends('layouts.app', ['title' => 'Simulador de importación'])

@section('content')
    <x-page-header title="Simulador de importación"
                   subtitle="Calcula cuánto te costaría tener un producto en tu bodega antes de comprarlo. No se guarda nada." />

    {{-- Móvil: el formulario y debajo el resultado. Escritorio (md:): dos columnas, el resultado a la derecha. --}}
    <div class="grid grid-cols-1 gap-6 md:grid-cols-2 md:items-start">

        {{--
            method="GET": simular no cambia nada en la base, así que no hace falta POST ni token CSRF.
            Sin JavaScript, el botón Calcular envía el formulario y vuelve la página con el resultado.
            Con JavaScript, app.js (initSimulator) envía estos mismos campos mientras el usuario escribe.
        --}}
        <x-panel as="form" method="GET" action="{{ route('simulator.calculate') }}" novalidate
                 data-simulator data-simulator-result="simulator-result" class="grid grid-cols-1 gap-5 p-4">

            {{-- <fieldset> agrupa campos relacionados y <legend> los nombra (también para lectores de pantalla) --}}
            <fieldset class="grid grid-cols-1 gap-4">
                <legend class="mb-3 text-sm font-semibold text-primario">Producto</legend>

                {{-- Dropdowns en cascada Sección → Capítulo → Partida (componente compartido) --}}
                <x-tariff-cascade :sections="$sections" :chapters="$chapters" :items="$items" />

                <x-field name="quantity" label="Cantidad (unidades)" required>
                    <x-input name="quantity" required inputmode="numeric" autocomplete="off"
                             value="{{ old('quantity', request('quantity')) }}" placeholder="10" />
                </x-field>
            </fieldset>

            {{-- Valores en dos columnas desde sm: (pantallas medianas); en el celular, uno debajo de otro --}}
            <fieldset class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <legend class="mb-3 text-sm font-semibold text-primario">Valores en dólares</legend>

                <x-field name="unit_fob" label="Valor FOB unitario" required hint="Precio de cada unidad en origen.">
                    <x-input name="unit_fob" required inputmode="decimal" autocomplete="off" class="font-mono"
                             value="{{ old('unit_fob', request('unit_fob')) }}" placeholder="800,00" />
                </x-field>

                <x-field name="freight" label="Flete" required hint="Transporte internacional.">
                    <x-input name="freight" required inputmode="decimal" autocomplete="off" class="font-mono"
                             value="{{ old('freight', request('freight')) }}" placeholder="640,00" />
                </x-field>

                <x-field name="insurance" label="Seguro" required hint="Escribe 0 si no aplica.">
                    <x-input name="insurance" required inputmode="decimal" autocomplete="off" class="font-mono"
                             value="{{ old('insurance', request('insurance')) }}" placeholder="80,00" />
                </x-field>

                <x-field name="local_costs" label="Gastos locales" hint="Opcional: bodegaje, transporte interno, agente.">
                    <x-input name="local_costs" inputmode="decimal" autocomplete="off" class="font-mono"
                             value="{{ old('local_costs', request('local_costs')) }}" placeholder="0,00" />
                </x-field>
            </fieldset>

            {{--
                <output> es la etiqueta de HTML para "resultado de un cálculo" y los lectores de pantalla
                la anuncian sola cuando cambia. app.js escribe aquí el total de cada simulación.
                En el celular queda fija abajo (sticky) para ver el total mientras se escribe.
                empty:hidden la oculta mientras no haya un resultado.
            --}}
            <output id="simulator-summary" for="unit_fob freight insurance local_costs quantity tariff_item_id"
                    class="sticky bottom-0 -mx-4 border-t border-borde bg-superficie px-4 py-3 text-sm font-semibold text-primario empty:hidden md:static md:mx-0 md:rounded-md md:border md:bg-primario-claro"></output>

            <p class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <span class="text-xs text-texto-suave">El resultado se actualiza mientras escribes.</span>
                <x-button>Calcular</x-button>
            </p>
        </x-panel>

        {{-- Resultado: lo dibuja el servidor (simulator/_result) y JavaScript solo lo reemplaza --}}
        <section id="simulator-result" aria-labelledby="simulator-result-title" class="md:sticky md:top-4">
            @if ($result)
                @include('simulator._result', $result)
            @else
                <x-panel class="p-5">
                    <h2 id="simulator-result-title" class="text-base font-semibold text-primario">Resultado</h2>
                    <p class="mt-2 text-sm text-texto-suave">
                        Elige la partida y escribe la cantidad y los valores. Aquí verás el costo total puesto en
                        bodega, el costo por unidad y de qué se compone cada dólar que pagas.
                    </p>
                </x-panel>
            @endif
        </section>
    </div>
@endsection
