<?php

namespace App\Models;

use App\Enums\Compliance;
use App\Enums\CustomsChannel;
use App\Enums\ImportStatus;
use App\Enums\TransportMode;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Importación. Concentra la lógica del Core: CIF, tributos, costo puesto en bodega y desviación. */
class Import extends Model
{
    protected $fillable = [
        'code', 'client_id', 'operator_id', 'supplier_id', 'transport_mode', 'incoterm',
        'freight', 'insurance', 'local_costs', 'status', 'customs_channel',
        'shipped_at', 'estimated_release_at', 'released_at', 'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'transport_mode' => TransportMode::class,
            'status' => ImportStatus::class,
            'customs_channel' => CustomsChannel::class,
            'freight' => 'decimal:2',
            'insurance' => 'decimal:2',
            'local_costs' => 'decimal:2',
            'shipped_at' => 'date',
            'estimated_release_at' => 'date',
            'released_at' => 'date',
            'delivered_at' => 'date',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ImportItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(TrackingEvent::class)->orderBy('event_date');
    }

    public function totalFob(): float
    {
        return round($this->items->sum(fn (ImportItem $item) => $item->fobTotal()), 2);
    }

    /** CIF = FOB + Flete + Seguro */
    public function calculateCif(): float
    {
        return round($this->totalFob() + (float) $this->freight + (float) $this->insurance, 2);
    }

    public function calculateTaxes(): float
    {
        return $this->liquidation()['totals']['taxes'];
    }

    public function calculateLandedCost(): float
    {
        return $this->liquidation()['totals']['total'];
    }

    public function isReleased(): bool
    {
        return $this->released_at !== null;
    }

    /** ¿La registró este operador? Cada operador trabaja solo con sus importaciones. */
    public function isOperatedBy(User $user): bool
    {
        return $this->operator()->is($user);
    }

    /** ¿Es de este cliente? Un cliente solo ve sus propias importaciones. */
    public function belongsToClient(User $user): bool
    {
        return $this->client()->is($user);
    }

    /**
     * Alta de una importación por un operador: recibe el código correlativo, queda en estado
     * Registrada y nace con su primer evento. Todo en una transacción: o se guarda completa o nada.
     */
    public static function register(array $data, User $operator): self
    {
        return DB::transaction(function () use ($data, $operator) {
            $import = static::create([
                ...$data,
                'code' => static::nextCode(),
                'operator_id' => $operator->id,
                'status' => ImportStatus::Registrada,
            ]);

            // Al minuto exacto, como los eventos que se cargan desde el formulario (que no tiene segundos):
            // así el siguiente evento puede llevar la misma hora y no queda "antes" del primero.
            $import->registerEvent([
                'status' => ImportStatus::Registrada,
                'event_date' => now()->startOfMinute(),
                'location' => 'Oficina de la agencia',
                'note' => 'Importación registrada.',
            ], $operator);

            return $import;
        });
    }

    /**
     * Una importación liberada o entregada tiene su liquidación cerrada:
     * ya no se cambian sus datos ni sus productos.
     */
    public function acceptsChanges(): bool
    {
        return ! $this->status->reached(ImportStatus::Liberada);
    }

    /** Siguiente código correlativo del año en curso: IMP-2026-0007. */
    public static function nextCode(): string
    {
        $prefix = 'IMP-'.now()->year.'-';

        $last = static::where('code', 'like', $prefix.'%')->orderByDesc('code')->value('code');
        $number = $last ? (int) substr($last, -4) + 1 : 1;

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Registra un evento de seguimiento y actualiza la importación en una sola transacción:
     * si algo falla, no queda un evento sin su cambio de estado (ni al revés).
     * El estado pasa al del evento y las fechas clave se llenan solas con la fecha del evento.
     */
    public function registerEvent(array $data, User $user): TrackingEvent
    {
        return DB::transaction(function () use ($data, $user) {
            $event = $this->events()->create([
                'user_id' => $user->id,
                'status' => $data['status'],
                'event_date' => $data['event_date'],
                'location' => $data['location'],
                'note' => $data['note'] ?? null,
            ]);

            $status = $event->status;
            $date = $event->event_date->toDateString();

            $this->status = $status;

            // Si se salta un estado (p. ej. de Registrada directo a En tránsito), la fecha igual se completa.
            if ($status->reached(ImportStatus::Embarcada) && ! $this->shipped_at) {
                $this->shipped_at = $date;
            }
            if ($status->reached(ImportStatus::Liberada) && ! $this->released_at) {
                $this->released_at = $date;
            }
            if ($status === ImportStatus::Entregada) {
                $this->delivered_at = $date;
            }
            if (! empty($data['customs_channel'])) {
                $this->customs_channel = $data['customs_channel'];
            }

            $this->save();

            return $event;
        });
    }

    /**
     * Historial: desviación promedio de las importaciones ya liberadas, por tipo de transporte.
     * Ej.: ['MARITIMO' => 0.095, 'AEREO' => -0.143] = las marítimas se liberan 9,5% más tarde de lo estimado.
     *
     * @return array<string, float>
     */
    public static function historicalDeviationByMode(): array
    {
        return static::whereNotNull('released_at')
            ->whereNotNull('shipped_at')
            ->whereNotNull('estimated_release_at')
            ->get()
            ->groupBy(fn (Import $import) => $import->transport_mode->value)
            ->map(fn ($imports) => $imports->avg(fn (Import $import) => $import->calculateDeviation()))
            ->all();
    }

    /**
     * ALERTA TEMPRANA: para una carga embarcada que aún no se libera, anticipa el semáforo.
     *
     * 1. Toma los días estimados (embarque → liberación estimada).
     * 2. Los ajusta con el retraso promedio del historial de su mismo transporte.
     * 3. Si hoy ya pasó esa fecha y la carga sigue sin liberarse, la fecha esperada es hoy.
     * 4. Con esa fecha calcula la desviación esperada y su semáforo, igual que calculateDeviation().
     *
     * @param  array<string, float>  $history  resultado de historicalDeviationByMode()
     * @return array{date: Carbon, days_late: int, compliance: Compliance, overdue: bool}|null
     */
    public function forecast(array $history): ?array
    {
        if ($this->isReleased() || ! $this->shipped_at || ! $this->estimated_release_at) {
            return null;
        }

        $estimatedDays = $this->shipped_at->diffInDays($this->estimated_release_at);
        if ($estimatedDays <= 0) {
            return null;
        }

        $average = $history[$this->transport_mode->value] ?? 0.0;   // sin historial: se asume a tiempo
        $expected = $this->shipped_at->copy()->addDays((int) round($estimatedDays * (1 + $average)));

        $today = now()->startOfDay();
        if ($expected->lessThan($today)) {
            $expected = $today;
        }

        $expectedDays = $this->shipped_at->diffInDays($expected);

        return [
            'date' => $expected,
            'days_late' => (int) round($expectedDays - $estimatedDays),
            'compliance' => Compliance::fromDeviation(($expectedDays - $estimatedDays) / $estimatedDays),
            'overdue' => $today->greaterThan($this->estimated_release_at),
        ];
    }

    /** Desviación = (Días reales − Días estimados) ÷ Días estimados */
    public function calculateDeviation(): ?float
    {
        if (! $this->isReleased() || ! $this->shipped_at || ! $this->estimated_release_at) {
            return null;
        }

        $estimated = $this->shipped_at->diffInDays($this->estimated_release_at);
        $real = $this->shipped_at->diffInDays($this->released_at);

        return $estimated > 0 ? ($real - $estimated) / $estimated : null;
    }

    public function getCompliance(): ?Compliance
    {
        $deviation = $this->calculateDeviation();

        return $deviation === null ? null : Compliance::fromDeviation($deviation);
    }

    /**
     * Liquidación de la importación con las tasas vigentes que configura el Administrador.
     *
     * @return array{items: array<int, array>, totals: array<string, float>, rates: array<string, float>}
     */
    public function liquidation(): array
    {
        $this->loadMissing('items.tariffItem');

        $rates = [
            'iva' => TaxRate::rateFor(TaxRate::IVA),
            'fodinfa' => TaxRate::rateFor(TaxRate::FODINFA),
        ];

        // El flete, el seguro y los gastos locales son de toda la importación:
        // se reparten entre los productos según el FOB de cada uno.
        $fobs = $this->items->map(fn (ImportItem $item) => $item->fobTotal())->all();
        $freightAndInsurance = Money::distribute((float) $this->freight + (float) $this->insurance, $fobs);
        $localCosts = Money::distribute((float) $this->local_costs, $fobs);

        $rows = [];
        foreach ($this->items->values() as $i => $item) {
            $rows[] = $item->liquidate($freightAndInsurance[$i], $localCosts[$i], $rates['iva'], $rates['fodinfa']);
        }

        $sum = fn (string $key) => round(array_sum(array_column($rows, $key)), 2);

        $totals = [
            'fob' => $sum('fob'),
            'cif' => $sum('cif'),
            'ad_valorem' => $sum('ad_valorem'),
            'fodinfa' => $sum('fodinfa'),
            'iva' => $sum('iva'),
            'taxes' => $sum('taxes'),
            'local_costs' => $sum('local_costs'),
            'total' => $sum('total'),
        ];
        $totals['over_fob'] = $totals['fob'] > 0 ? ($totals['total'] - $totals['fob']) / $totals['fob'] : 0.0;

        return ['items' => $rows, 'totals' => $totals, 'rates' => $rates];
    }

    /**
     * Lo que muestran las pantallas de detalle (Administrador, Operador y Cliente):
     * liquidación, desviación, semáforo y pronóstico de la alerta temprana.
     */
    public function report(): array
    {
        $liquidation = $this->liquidation();

        return [
            'liquidation' => $liquidation,
            'totals' => $liquidation['totals'],
            'deviation' => $this->calculateDeviation(),
            'compliance' => $this->getCompliance(),
            'forecast' => $this->forecast(static::historicalDeviationByMode()),
        ];
    }

    /**
     * Importación de prueba para el simulador: un solo producto, armada en memoria y NUNCA guardada.
     * Así el simulador calcula con los mismos métodos que una importación real
     * y no hay una segunda copia de las fórmulas que se pueda desalinear.
     */
    public static function simulation(
        TariffItem $tariffItem,
        int $quantity,
        float $unitFob,
        float $freight,
        float $insurance,
        float $localCosts = 0,
    ): self {
        $import = new self([
            'freight' => $freight,
            'insurance' => $insurance,
            'local_costs' => $localCosts,
        ]);

        $item = new ImportItem([
            'description' => $tariffItem->description,
            'quantity' => $quantity,
            'unit_fob' => $unitFob,
        ]);

        // setRelation coloca las relaciones sin consultar la base de datos:
        // liquidation() encuentra el producto y su partida ya cargados y los usa tal cual.
        $item->setRelation('tariffItem', $tariffItem);

        return $import->setRelation('items', new Collection([$item]));
    }

    /**
     * Composición del costo puesto en bodega: cuánto pesa cada parte sobre el total.
     * Recibe la liquidación ya calculada para no repetir el cálculo.
     * Las partes suman exactamente el total, así que los porcentajes suman 100%.
     *
     * @return array<string, array{amount: float, share: float}>
     */
    public function costBreakdown(array $liquidation): array
    {
        $totals = $liquidation['totals'];

        $parts = [
            'fob' => $totals['fob'],
            'freight_insurance' => round($totals['cif'] - $totals['fob'], 2),   // flete + seguro
            'ad_valorem' => $totals['ad_valorem'],
            'fodinfa' => $totals['fodinfa'],
            'iva' => $totals['iva'],
            'local_costs' => $totals['local_costs'],
        ];

        return array_map(fn (float $amount) => [
            'amount' => $amount,
            'share' => $totals['total'] > 0 ? $amount / $totals['total'] : 0.0,
        ], $parts);
    }
}
