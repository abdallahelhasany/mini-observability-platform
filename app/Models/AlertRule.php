<?php

namespace App\Models;

use App\Enums\AlertType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AlertRule extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => AlertType::class,
            'threshold' => 'float',
            'enabled' => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function states(): HasMany
    {
        return $this->hasMany(AlertState::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(AlertEvent::class);
    }

    public function describe(): string
    {
        $scope = $this->type === AlertType::IssueFrequency ? 'any issue' : ($this->endpoint ?: 'all endpoints');
        $t = rtrim(rtrim(number_format($this->threshold, 2, '.', ''), '0'), '.');

        $sep = $this->type === AlertType::ErrorRate ? '' : ' ';

        return "{$this->type->label()} {$t}{$sep}{$this->type->unit()} in {$this->window_minutes} min ({$scope})";
    }
}
