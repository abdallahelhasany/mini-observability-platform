<?php

namespace App\Models;

use App\Enums\IssueStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Issue extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => IssueStatus::class,
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
            'occurrences' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function buckets(): HasMany
    {
        return $this->hasMany(IssueBucket::class);
    }

    public function samples(): HasMany
    {
        return $this->hasMany(ErrorSample::class);
    }
}
