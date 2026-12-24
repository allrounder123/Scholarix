<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'requested_by',
    'trigger',
    'status',
    'started_at',
    'completed_at',
    'queries',
    'results',
    'created_count',
    'updated_count',
    'skipped_count',
    'source_errors',
    'expired_count',
    'message',
])]
class ScholarshipDiscoveryRun extends Model
{
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
