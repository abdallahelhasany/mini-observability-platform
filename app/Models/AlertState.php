<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertState extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['firing' => 'boolean', 'since' => 'datetime'];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
    }
}
