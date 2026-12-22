<?php

namespace App\Models;

use App\Enums\ProductionSource;
use App\Enums\PublisherType;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * App\Models\Production
 *
 * @property int $id
 * @property string $title
 * @property int $year
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $publisher_type
 * @property int|null $publisher_id
 * @property string|null $last_qualis
 * @property int|null $stratum_qualis_id
 * @property int|null $sequence_number
 * @property string|null $doi
 * @property string|null $source
 * @property string|null $home_page
 * @property string|null $nature
 * @property-read Collection|User[] $isWroteBy
 * @property-read int|null $is_wrote_by_count
 * @property-read Model|Eloquent $publisher
 *
 * @method static Builder|Production newModelQuery()
 * @method static Builder|Production newQuery()
 * @method static Builder|Production query()
 * @method static Builder|Production whereCreatedAt($value)
 * @method static Builder|Production whereDoi($value)
 * @method static Builder|Production whereId($value)
 * @method static Builder|Production whereLastQualis($value)
 * @method static Builder|Production wherePublisherId($value)
 * @method static Builder|Production wherePublisherType($value)
 * @method static Builder|Production whereSequenceNumber($value)
 * @method static Builder|Production whereStratumQualisId($value)
 * @method static Builder|Production whereTitle($value)
 * @method static Builder|Production whereUpdatedAt($value)
 * @method static Builder|Production whereYear($value)
 * @method static void saveInterTable()
 * @method static void removeInterTable()
 *
 * @mixin Eloquent
 */
class Production extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'year',
        'publisher_type',
        'publisher_id',
        'doi',
        'source',
        'stratum_qualis_id',
        'home_page',
        'nature',
    ];

    /** Controle interno do reenvio do Lattes; há rotas que devolvem o model cru. */
    protected $hidden = ['manual_fields'];

    protected $casts = [
        'publisher_type' => PublisherType::class,
        'source' => ProductionSource::class,
        'manual_fields' => 'array',
    ];

    /** Campos que a pessoa ajusta à mão e o reenvio do Lattes não sobrescreve. */
    public const MANUAL_FIELDS = ['title', 'year', 'doi', 'nature', 'publisher_id', 'publisher_type', 'home_page'];

    /**
     * boot the model by setting the production qualis
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function (self $production) {
            $production->setQualis();
            $production->protectHandRegistered();
        });

        static::updating(function (self $production) {
            $production->setQualis();
        });

        static::deleting(function (self $production) {
            $production->isWroteBy()->detach();
        });
    }

    /**
     * Establishes a relationship of belonging-to-many with the user model. When the user write the production.
     *
     * @return BelongsToMany a user can have several products
     */
    public function isWroteBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'users_productions', 'productions_id', 'users_id');
    }

    /**
     * Establishes a relationship of belonging-to-many with the user model. When the user write the production.
     *
     * @return BelongsTo a user can have several products
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(Publishers::class, 'publisher_id', 'id');
    }

    /**
     * Scope a query to include only productions of a specific user.
     */
    public function scopeOfUser($query, $userId)
    {
        return $query->whereHas('isWroteBy', function ($q) use ($userId) {
            $q->where('users.id', $userId);
        });
    }

    /**
     * Scope a query to include only productions written by users of a specific type.
     */
    public function scopeOfUserType($query, $type)
    {
        return $query->whereHas('isWroteBy', function ($q) use ($type) {
            $q->where('users.type', $type);
        });
    }

    /**
     * Scope a query to eager load publisher and its stratum qualis.
     */
    public function scopeWithPublisherAndQualis($query)
    {
        return $query->with(['publisher', 'publisher.stratumQualis']);
    }

    /**
     * Insert related models when working with many-to-many relations
     *
     * @param int id to create the relationship between production and user
     */
    public function saveInterTable($users_id): void
    {
        $this->isWroteBy()->attach($users_id);
    }

    /** Cadastro à mão ou pelo DOI não veio do Lattes: todos os campos ficam protegidos. */
    private function protectHandRegistered(): void
    {
        if (! in_array($this->source, [ProductionSource::MANUAL, ProductionSource::DOI], true)) {
            return;
        }

        $this->manual_fields = array_replace(
            array_fill_keys(self::MANUAL_FIELDS, null),
            array_intersect_key($this->getAttributes(), array_flip(self::MANUAL_FIELDS)),
        );
    }

    /**
     * Registra os campos alterados à mão, guardando o valor que veio do Lattes.
     * O valor guardado é o que permite reconhecer a produção no reenvio mesmo com o título trocado.
     */
    public function markManualEdits(): void
    {
        $edited = array_intersect(array_keys($this->getDirty()), self::MANUAL_FIELDS);
        $manual = $this->manual_fields ?? [];

        foreach ($edited as $field) {
            // Não usa ??=: null também é valor do Lattes (ex.: item sem DOI) e não pode ser trocado na 2ª edição.
            if (! array_key_exists($field, $manual)) {
                $manual[$field] = $this->getRawOriginal($field);
            }
        }

        $this->manual_fields = $manual === [] ? null : $manual;
        $this->source = ProductionSource::MANUAL;
    }

    /**
     * Atualiza com o Lattes sem tocar nos campos ajustados à mão.
     * Desses, só o valor do Lattes guardado muda, para casar no próximo reenvio.
     */
    public function applyLattes(array $data): void
    {
        $manual = $this->manual_fields ?? [];

        foreach (array_intersect_key($data, $manual) as $field => $value) {
            $manual[$field] = $field === 'year' ? (int) $value : $value;
        }

        $this->fill(array_diff_key($data, $manual));
        $this->manual_fields = $manual === [] ? null : $manual;

        // Com campos protegidos, a origem (manual ou doi) não volta para "xml".
        if ($manual !== []) {
            $this->source = $this->getOriginal('source');
        }

        $this->save();
    }

    /**
     * Produção que corresponde ao item do Lattes: pelo DOI ou, sem achar, por título + ano.
     * Também compara com o valor do Lattes guardado nos campos ajustados à mão.
     *
     * @param  string|null  $rawDoi  DOI como veio do XML: importações antigas gravaram sem normalizar
     */
    public static function findFromLattes(?string $doi, string $title, int $year, ?string $rawDoi = null): ?self
    {
        $sameDoi = $doi ? self::findByDoi($doi) ?? self::findByDoi($rawDoi ?? $doi) : null;

        return $sameDoi ?? self::query()
            ->where(fn (Builder $q) => $q->where('title', $title)->orWhere('manual_fields->title', $title))
            ->where(fn (Builder $q) => $q->where('year', $year)->orWhere('manual_fields->year', $year))
            // Se o item tem DOI, só casa com produção sem DOI: DOIs diferentes são trabalhos diferentes.
            ->where(fn (Builder $q) => $q->whereNull('doi')
                ->when(! $doi, fn (Builder $q) => $q->orWhereJsonContainsKey('manual_fields->doi')))
            ->first();
    }

    private static function findByDoi(string $doi): ?self
    {
        return self::where('doi', $doi)->first() ?? self::where('manual_fields->doi', $doi)->first();
    }

    /**
     * Does the mapping and sets the stratum qualis of a given production
     */
    protected function setQualis(): void
    {
        if ($this->publisher) {
            $this->last_qualis = $this->publisher->last_qualis;
            $this->stratum_qualis_id = $this->publisher->stratum_qualis_id;
        }
    }
}
