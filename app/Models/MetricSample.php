<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MetricSample extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'status' => 'integer', 'duration_ms' => 'integer'];
    }
}
