<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Registrada = 'REGISTRADA';
    case Embarcada = 'EMBARCADA';
    case EnTransito = 'EN_TRANSITO';
    case Arribo = 'ARRIBO';
    case EnAforo = 'EN_AFORO';
    case Liberada = 'LIBERADA';
    case Entregada = 'ENTREGADA';

    public function label(): string
    {
        return match ($this) {
            self::Registrada => 'Registrada',
            self::Embarcada => 'Embarcada',
            self::EnTransito => 'En tránsito',
            self::Arribo => 'Arribo',
            self::EnAforo => 'En aforo',
            self::Liberada => 'Liberada',
            self::Entregada => 'Entregada',
        };
    }

    /** Clases de Tailwind para la etiqueta de estado. */
    public function badge(): string
    {
        return match ($this) {
            self::Registrada => 'bg-slate-100 text-slate-700',
            self::Embarcada, self::EnTransito => 'bg-blue-50 text-blue-700',
            self::Arribo, self::EnAforo => 'bg-amber-50 text-amber-700',
            self::Liberada, self::Entregada => 'bg-green-50 text-green-700',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Etapa del tablero del operador. Los 7 estados se agrupan en 4 columnas
     * para que el tablero quepa completo en una pantalla de escritorio.
     */
    public function phase(): string
    {
        return match ($this) {
            self::Registrada => 'Por embarcar',
            self::Embarcada, self::EnTransito => 'En camino',
            self::Arribo, self::EnAforo => 'En aduana',
            self::Liberada, self::Entregada => 'Cerradas',
        };
    }

    /** Las 4 etapas del tablero, en orden. */
    public static function phases(): array
    {
        return array_values(array_unique(array_map(fn (self $status) => $status->phase(), self::cases())));
    }

    /** Posición en el recorrido de la carga: Registrada = 1 … Entregada = 7. */
    public function step(): int
    {
        return array_search($this, self::cases(), true) + 1;
    }

    /** ¿Este estado ya alcanzó (o pasó) a $other? Ej.: EnAforo->reached(Embarcada) = true. */
    public function reached(self $other): bool
    {
        return $this->step() >= $other->step();
    }

    /**
     * Estados a los que se puede pasar desde este: solo hacia adelante (una carga no vuelve atrás).
     * Se puede saltar alguno (un envío aéreo puede ir de Embarcada directo a Arribo).
     *
     * @return array<int, self>
     */
    public function following(): array
    {
        return array_slice(self::cases(), $this->step());
    }
}
