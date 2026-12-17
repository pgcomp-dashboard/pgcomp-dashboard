<?php

namespace App\Models;

use App\Enums\AwardScope;
use App\Enums\AwardSource;
use App\Enums\AwardStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Award extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'granting_type_id',
        'grantor_id',
        'year',
        'scope',
        'award_category_id',
        'description',
        'url',
        'attachment_path',
        'attachment_name',
        'source',
        'source_reference',
    ];

    /** Mostrados em toda listagem, e o concedente entra no nome por extenso. */
    protected $with = ['grantingType', 'grantor'];

    protected $attributes = [
        'source' => 'manual',
        'status' => 'confirmed',
    ];

    protected $casts = [
        'year' => 'integer',
        'scope' => AwardScope::class,
        'source' => AwardSource::class,
        'status' => AwardStatus::class,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function winners(): HasMany
    {
        return $this->hasMany(AwardWinner::class)->with('user')->orderBy('id');
    }

    /** Nome do prêmio com o concedente, se houver: "Best Paper – SBES". */
    public function fullName(): string
    {
        return implode(' – ', array_filter([$this->title, $this->grantor?->name], fn (?string $part) => filled($part)));
    }

    /** Só prêmios confirmados: os que aparecem na página pública e contam nos indicadores. */
    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('awards.status', AwardStatus::CONFIRMED->value);
    }

    public function scopeToReview(Builder $query): Builder
    {
        return $query->where('awards.status', AwardStatus::TO_REVIEW->value);
    }

    public function isToReview(): bool
    {
        return $this->status === AwardStatus::TO_REVIEW;
    }

    /**
     * O que falta preencher para confirmar o prêmio a revisar.
     *
     * @return list<string>
     */
    public function missingFields(): array
    {
        if (! $this->isToReview()) {
            return [];
        }

        return array_keys(array_filter([
            'category' => $this->award_category_id === null,
            'scope' => $this->scope === null,
        ]));
    }

    public function inclusionNotices(): HasMany
    {
        return $this->hasMany(AwardInclusionNotice::class);
    }

    /** Prêmios cadastrados pelo usuário. */
    public function scopeOfUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /** Prêmios em que o usuário é envolvido: cadastrante ou premiado vinculado. */
    public function scopeInvolving(Builder $query, int $userId): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('user_id', $userId)
            ->orWhereHas('winners', fn (Builder $w) => $w->where('user_id', $userId)));
    }

    public function isSubmittedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    public function hasLinkedWinner(User $user): bool
    {
        return $this->winners()->where('user_id', $user->id)->exists();
    }

    public function isInvolving(User $user): bool
    {
        return $this->isSubmittedBy($user) || $this->hasLinkedWinner($user);
    }

    public function grantingType(): BelongsTo
    {
        return $this->belongsTo(AwardGrantingType::class, 'granting_type_id');
    }

    public function grantor(): BelongsTo
    {
        return $this->belongsTo(AwardGrantor::class, 'grantor_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AwardCategory::class, 'award_category_id');
    }
}
