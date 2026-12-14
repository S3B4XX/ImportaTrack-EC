@use('App\Support\Money')

{{--
    Resultado del simulador. Esta misma vista se usa:
    - dentro de la página completa (botón Calcular, sin JavaScript), y
    - como respuesta de fetch (cálculo en vivo): el servidor arma el HTML y JavaScript solo lo pega.
    Así las cifras se formatean en un solo lugar (Money) y no hay fórmulas repetidas en JavaScript.
--}}
@php
    // Nombre y color de cada parte del costo, en el orden fijo de la barra y de la tabla.
    // Las clases se escriben completas para que Tailwind las encuentre al compilar.
    // "ink" es el color del texto dentro del bloque: blanco sobre los fondos oscuros, oscuro sobre los claros.
    $parts = [
        'fob' => ['label' => 'Mercadería (FOB)', 'color' => 'bg-costo-fob', 'ink' => 'text-white'],
        'freight_insurance' => ['label' => 'Flete y seguro', 'color' => 'bg-costo-flete', 'ink' => 'text-texto'],
        'ad_valorem' => ['label' => 'Ad Valorem '.Money::formatPercent($row['ad_valorem_rate']), 'color' => 'bg-costo-advalorem', 'ink' => 'text-texto'],
        'fodinfa' => ['label' => 'FODINFA '.Money::formatPercent($rates['fodinfa']), 'color' => 'bg-costo-fodinfa', 'ink' => 'text-texto'],
        'iva' => ['label' => 'IVA '.Money::formatPercent($rates['iva']), 'color' => 'bg-costo-iva', 'ink' => 'text-texto'],
        'local_costs' => ['label' => 'Gastos locales', 'color' => 'bg-costo-locales', 'ink' => 'text-white'],
    ];

    $percent = fn (float $share) => number_format($share * 100, 1, ',', '').'%';
    $taxesShare = $breakdown['ad_valorem']['share'] + $breakdown['fodinfa']['share'] + $breakdown['iva']['share'];
@endphp

{{-- data-summary: el texto corto que app.js muestra en el <output> del formulario --}}
<x-panel as="article" class="p-4"
         data-summary="Costo total {{ Money::format($totals['total']) }} · {{ Money::format($row['unit_cost']) }} por unidad">
    <h2 id="simulator-result-title" class="text-base font-semibold text-primario">Resultado de la simulación</h2>
    <p class="mt-1 font-mono text-xs text-texto-suave">{{ $row['tariff_code'] }} · {{ $row['quantity'] }} {{ $row['quantity'] === 1 ? 'unidad' : 'unidades' }}</p>

    {{-- Las dos cifras que responden la pregunta del cliente. <dl>: dato → valor --}}
    <dl class="mt-3 grid grid-cols-2 gap-px overflow-hidden rounded-md border border-borde bg-borde">
        <div class="bg-superficie p-3">
            <dt class="text-xs text-texto-suave">Costo total puesto en bodega</dt>
            <dd class="mt-1 text-xl font-semibold md:text-2xl">{{ Money::format($totals['total']) }}</dd>
            <dd class="text-xs text-texto-suave">{{ $percent($totals['over_fob']) }} más que el FOB</dd>
        </div>
        <div class="bg-superficie p-3">
            <dt class="text-xs text-texto-suave">Costo por unidad en bodega</dt>
            <dd class="mt-1 text-xl font-semibold md:text-2xl">{{ Money::format($row['unit_cost']) }}</dd>
            <dd class="text-xs text-texto-suave">con tributos y gastos</dd>
        </div>
    </dl>

    <figure class="mt-5 mb-4">
        <figcaption class="mb-2 text-sm font-medium">¿De qué se compone el costo?</figcaption>

        {{--
            Barra segmentada: cada bloque crece en proporción a lo que esa parte pesa sobre el total
            (flex-grow). El valor va en style porque es un dato calculado: Tailwind no conoce valores
            que cambian en cada simulación. gap-0.5 deja 2 px entre bloques para distinguirlos.
            El porcentaje se escribe dentro solo si el bloque es ancho (14% o más); el resto se lee en la tabla.
            aria-hidden: los lectores de pantalla leen la tabla, que tiene las mismas cifras.
        --}}
        <div class="flex h-7 w-full gap-0.5" aria-hidden="true">
            @foreach ($breakdown as $key => $part)
                @continue($part['amount'] <= 0)
                <span class="{{ $parts[$key]['color'] }} {{ $parts[$key]['ink'] }} flex min-w-0 basis-0 items-center rounded px-1.5 text-xs font-semibold"
                      style="flex-grow: {{ number_format($part['share'], 4, '.', '') }}"
                      title="{{ $parts[$key]['label'] }}: {{ Money::format($part['amount']) }} ({{ $percent($part['share']) }})">
                    @if ($part['share'] >= 0.14)
                        {{ round($part['share'] * 100) }}%
                    @endif
                </span>
            @endforeach
        </div>
    </figure>

    {{--
        La tabla es la leyenda de la barra: cada fila lleva el cuadrito de su color al lado del nombre.
        En el celular no caben tres columnas: el % se muestra debajo del monto (sm:hidden)
        y la columna "% del total" aparece desde sm: (hidden sm:table-cell).
    --}}
    <x-table caption="Composición del costo simulado, en dólares">
        <thead>
        <tr>
            <th scope="col">Concepto</th>
            <th scope="col" class="num">Monto</th>
            <th scope="col" class="num hidden sm:table-cell">% del total</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($breakdown as $key => $part)
            <tr>
                <td>
                    <span class="flex items-center gap-2">
                        <span class="{{ $parts[$key]['color'] }} size-3 shrink-0 rounded-sm" aria-hidden="true"></span>
                        {{ $parts[$key]['label'] }}
                    </span>
                </td>
                <td class="num">
                    {{ Money::format($part['amount']) }}
                    <span class="block text-xs text-texto-suave sm:hidden">{{ $percent($part['share']) }}</span>
                </td>
                <td class="num hidden sm:table-cell">{{ $percent($part['share']) }}</td>
            </tr>
            @if ($key === 'freight_insurance')
                {{-- Subtotal CIF: es la base sobre la que se calculan los tributos de las filas siguientes --}}
                <tr class="bg-fondo">
                    <td class="text-texto-suave">= <abbr title="Costo, seguro y flete">CIF</abbr>, base de los tributos</td>
                    <td class="num text-texto-suave">{{ Money::format($totals['cif']) }}</td>
                    <td class="hidden sm:table-cell"></td>
                </tr>
            @endif
        @endforeach
        </tbody>
        <tfoot>
        <tr>
            <th scope="row">Costo total en bodega</th>
            <td class="num">{{ Money::format($totals['total']) }}</td>
            <td class="num hidden sm:table-cell">100%</td>
        </tr>
        <tr>
            <th scope="row">Tributos pagados</th>
            <td class="num">
                {{ Money::format($totals['taxes']) }}
                <span class="block text-xs font-normal text-texto-suave sm:hidden">{{ $percent($taxesShare) }}</span>
            </td>
            <td class="num hidden sm:table-cell">{{ $percent($taxesShare) }}</td>
        </tr>
        </tfoot>
    </x-table>

    <p class="mt-3 text-xs text-texto-suave">
        Estimación con las tasas vigentes del sistema. Es solo una simulación: no se guarda ni crea una importación.
    </p>
</x-panel>
