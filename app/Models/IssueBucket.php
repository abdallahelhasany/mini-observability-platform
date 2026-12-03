<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IssueBucket extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['bucket_at' => 'datetime', 'count' => 'integer'];
    }
}
