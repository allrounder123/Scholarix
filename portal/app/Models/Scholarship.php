<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'title',
    'organization',
    'country',
    'description',
    'degree_levels',
    'eligible_nationalities',
    'academic_fields',
    'eligibility_requirements',
    'funding_type',
    'benefits',
    'application_opening_date',
    'application_deadline',
    'official_application_url',
    'source_url',
    'external_id_source',
    'external_id',
    'verification_status',
    'last_verified_at',
    'status',
])]
class Scholarship extends Model
{
    public function scopePubliclyAvailable(Builder $query): Builder
    {
        return $query
            ->where('verification_status', 'verified')
            ->whereIn('status', ['active', 'upcoming'])
            ->where(function (Builder $builder): void {
                $builder->whereNull('application_deadline')
                    ->orWhereDate('application_deadline', '>=', today()->toDateString());
            });
    }

    public function isPubliclyAvailable(): bool
    {
        return $this->verification_status === 'verified'
            && in_array($this->status, ['active', 'upcoming'], true)
            && (
                $this->application_deadline === null
                || $this->application_deadline->toDateString() >= today()->toDateString()
            );
    }

    /**
     * Get the students who saved this scholarship.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'degree_levels' => 'array',
            'eligible_nationalities' => 'array',
            'academic_fields' => 'array',
            'eligibility_requirements' => 'array',
            'benefits' => 'array',
            'application_opening_date' => 'date',
            'application_deadline' => 'date',
            'last_verified_at' => 'datetime',
        ];
    }
}
