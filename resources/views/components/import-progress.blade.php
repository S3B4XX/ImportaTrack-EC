@props(['status'])

@use('App\Enums\ImportStatus')

{{--
    Avance de la carga en sus 7 estados (Registrada → Entregada).
    Es una lista ordenada: aria-current="step" marca el paso actual para los lectores de pantalla.
    En el celular solo se ven las barras y el texto "Paso 5 de 7"; los nombres aparecen desde md:.
--}}
<figure {{ $attributes }}>
    <figcaption class="text-sm">
        Paso {{ $status->step() }} de {{ count(ImportStatus::cases()) }}:
        <strong class="font-semibold text-primario">{{ $status->label() }}</strong>
    </figcaption>
    <ol class="mt-2 grid grid-cols-7 gap-1">
        @foreach (ImportStatus::cases() as $step)
            <li @if ($step === $status) aria-current="step" @endif>
                <span @class(['block h-2 rounded-full', 'bg-primario' => $status->reached($step), 'bg-borde' => ! $status->reached($step)]) aria-hidden="true"></span>
                <span @class([
                    'mt-1 hidden text-center text-xs leading-tight md:block',
                    'font-semibold text-primario' => $step === $status,
                    'text-texto-suave' => $step !== $status,
                ]) aria-hidden="true">{{ $step->label() }}</span>
                <span class="sr-only">{{ $step->label() }}: {{ $status->reached($step) ? 'completado' : 'pendiente' }}</span>
            </li>
        @endforeach
    </ol>
</figure>
