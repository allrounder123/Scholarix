<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name',
    'email',
    'password',
    'nationality',
    'degree_level',
    'academic_field',
    'education_level',
    'specific_degree',
    'country_preferences',
    'preferred_degree_levels',
    'preferred_funding_types',
    'language_test',
    'language_test_status',
    'cgpa',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the scholarships saved by the student.
     */
    public function scholarships(): BelongsToMany
    {
        return $this->belongsToMany(Scholarship::class)->withTimestamps();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'country_preferences' => 'array',
            'preferred_degree_levels' => 'array',
            'preferred_funding_types' => 'array',
            'cgpa' => 'decimal:2',
        ];
    }
}
