<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ErrorSample extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }
}
