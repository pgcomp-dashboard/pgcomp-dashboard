<?php

namespace App\Models;

use App\Domain\Qualis\ConferenceNameNormalizer;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Publishers extends Model
{
    use HasFactory;

    protected $fillable = [
        'id',
        'initials',
        'name',
        'publisher_type',
        'scopus_url',
        'sbc_adjustment',
        'percentile',
        'update_date',
        'tentative_date',
        'logs',
        'stratum_qualis_id',
        'is_approved',
    ];

    /** Campo interno de busca; a produção devolve o model cru (ProductionResource). */
    protected $hidden = ['normalized_name'];

    protected $casts = [
        'is_approved' => 'boolean',
    ];

    /** Mantém `normalized_name` em dia sempre que o nome é gravado pelo model (create, update, updateOrCreate). */
    protected function name(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => [
                'name' => $value,
                'normalized_name' => ConferenceNameNormalizer::normalize($value),
            ],
        );
    }

    public function issns(): HasMany
    {
        return $this->hasMany(PublisherIssn::class, 'publishers_id');
    }

    public function stratumQualis(): BelongsTo
    {
        return $this->belongsTo(StratumQualis::class, 'stratum_qualis_id');
    }

    public function scopeOnlyJournals($query)
    {
        return $query->where('publisher_type', 'journal');
    }

    public function scopeOnlyConferences($query)
    {
        return $query->where('publisher_type', 'conference');
    }

    public function scopeOnlyApproved($query)
    {
        return $query->where('is_approved', true);
    }

    public function scopeOnlyPending($query)
    {
        return $query->where('is_approved', false);
    }

    public function productions(): HasMany
    {
        return $this->hasMany(Production::class, 'publisher_id');
    }
}
