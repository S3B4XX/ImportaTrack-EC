<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Partida (subpartida) arancelaria con su porcentaje Ad Valorem. */
class TariffItem extends Model
{
    use HasFactory;

    protected $fillable = ['tariff_chapter_id', 'code', 'description', 'ad_valorem_rate'];

    protected function casts(): array
    {
        return ['ad_valorem_rate' => 'decimal:2'];
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(TariffChapter::class, 'tariff_chapter_id');
    }

    public function importItems(): HasMany
    {
        return $this->hasMany(ImportItem::class);
    }

    /** 8471500000 → 8471.50.00.00 */
    protected function formattedCode(): Attribute
    {
        return Attribute::get(function () {
            $c = $this->code;

            return strlen($c) === 10
                ? substr($c, 0, 4).'.'.substr($c, 4, 2).'.'.substr($c, 6, 2).'.'.substr($c, 8, 2)
                : $c;
        });
    }

    /**
     * Listas para la cascada Sección → Capítulo → Partida cuando la arma el servidor
     * (sin JavaScript, o al volver con un error de validación): si ya se eligió una sección,
     * se cargan sus capítulos; si se eligió un capítulo de esa sección, sus partidas.
     *
     * Solo aparecen secciones y capítulos que tienen partidas cargadas (whereHas): así el
     * simulador y el operador nunca eligen un capítulo vacío. El administrador, que es quien
     * carga partidas nuevas, sigue viendo el arancel completo en su propio formulario.
     *
     * @return array{sections: Collection, chapters: Collection, items: Collection}
     */
    public static function cascadeOptions(?int $sectionId, ?int $chapterId): array
    {
        $chapters = TariffChapter::where('tariff_section_id', (int) $sectionId)
            ->whereHas('items')
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        // Un capítulo que no es de la sección elegida no carga partidas.
        if (! $chapters->contains('id', (int) $chapterId)) {
            $chapterId = 0;
        }

        return [
            'sections' => TariffSection::whereHas('chapters.items')->orderBy('id')->get(['id', 'code', 'name']),
            'chapters' => $chapters,
            'items' => static::where('tariff_chapter_id', (int) $chapterId)->orderBy('code')->get(),
        ];
    }

    /**
     * Texto de la partida en los dropdowns: descripción corta y su Ad Valorem.
     * Lo usan la vista (sin JavaScript) y el JSON de la cascada (con JavaScript), así se ven igual.
     */
    protected function optionName(): Attribute
    {
        return Attribute::get(
            fn () => Str::limit($this->description, 70).' · AV '.Money::formatPercent($this->ad_valorem_rate)
        );
    }

    /** Búsqueda por código (con o sin puntos) o por descripción. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $digits = preg_replace('/\D/', '', $term);

        return $query->where(function (Builder $q) use ($term, $digits) {
            $q->whereRaw('LOWER(description) LIKE ?', ['%'.mb_strtolower($term).'%']);
            if ($digits !== '') {
                $q->orWhere('code', 'like', $digits.'%');
            }
        });
    }
}
