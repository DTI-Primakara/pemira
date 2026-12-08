<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    use HasFactory;

    protected $table = 'events';

    protected $fillable = [
        'period_id',
        'title',
        'type',
        'id_prodi',
    ];

    protected static function booted(): void
    {
        static::creating(function (Event $event) {
            $event->period_id ??= Period::activeId();
        });
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    /** Only the elections of the period being run now. */
    public function scopeForActivePeriod(Builder $query): Builder
    {
        return $query->where('period_id', Period::activeId());
    }

    /**
     * The elections a student with this study-programme code would be served
     * in the period being run now: university-wide ones plus their own
     * programme's, candidates attached and ordered, skipping any election that
     * has no candidates yet.
     *
     * This is only the shape of the ballot. Whether the student is allowed to
     * cast it is the roll's business, checked in User::eligibleEvents().
     */
    public function scopeServedTo(Builder $query, ?string $prodiCode): Builder
    {
        $periodId = Period::activeId();

        if ($periodId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('period_id', $periodId)
            ->where(function (Builder $query) use ($prodiCode) {
                $query->whereNull('id_prodi');

                if ($prodiCode !== null) {
                    $query->orWhere('id_prodi', $prodiCode);
                }
            })
            ->has('candidates')
            ->with(['candidates' => fn ($query) => $query->orderBy('number')])
            ->orderBy('id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function prodi(): BelongsTo
    {
        return $this->belongsTo(Prodi::class, 'id_prodi', 'id_prodi');
    }

    /**
     * University-wide elections have no study programme attached.
     */
    public function isUniversityWide(): bool
    {
        return $this->id_prodi === null;
    }
}
