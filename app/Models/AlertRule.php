<?php

namespace App\Models;

use App\Enums\AlertType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AlertRule extends Model
{
    public const STATUS_OK = 'ok';

    public const STATUS_BREACHING = 'breaching';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => AlertType::class,
            'enabled' => 'boolean',
            'threshold' => 'decimal:4',
            'status_changed_at' => 'datetime',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(AlertEvent::class);
    }

    public function scopeEnabled($query)
    {
        return $query->where('enabled', true);
    }

    public function describe(): string
    {
        $scope = $this->feature ?? 'all features';

        return match ($this->type) {
            AlertType::Budget => "{$scope}: spend above $".number_format((float) $this->threshold, 2).' per day',
            AlertType::QualityFloor => "{$scope}: quality below ".rtrim(rtrim(number_format((float) $this->threshold, 1), '0'), '.').'% (min '.$this->min_signals.' ratings)',
        };
    }
}
