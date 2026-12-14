@props(['forecast'])

{{--
    Alerta temprana (Import::forecast()): semáforo pronosticado de una carga que aún no se libera.
    Dice "Pronóstico" para que no se confunda con el semáforo real, que se calcula al liberar.
--}}
@if ($forecast)
    <span {{ $attributes->class('flex flex-col items-start gap-1') }}>
        <x-compliance-badge :compliance="$forecast['compliance']" prefix="Pronóstico: " />
        <span class="text-xs text-texto-suave">
            @if ($forecast['overdue'])
                {{-- Ya pasó la fecha estimada y la carga sigue sin liberarse --}}
                <strong class="font-semibold text-peligro">Plazo vencido:</strong>
                lleva {{ $forecast['days_late'] }} {{ $forecast['days_late'] === 1 ? 'día' : 'días' }} de retraso.
            @else
                Liberación esperada el {{ $forecast['date']->format('d/m/Y') }}
                @if ($forecast['days_late'] > 0)
                    ({{ $forecast['days_late'] }} {{ $forecast['days_late'] === 1 ? 'día' : 'días' }} tarde)
                @endif
            @endif
        </span>
    </span>
@endif
