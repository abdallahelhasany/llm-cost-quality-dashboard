<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertEvent extends Model
{
    public const BREACH = 'breach';

    public const RECOVERY = 'recovery';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'day' => 'date',
            'observed' => 'decimal:6',
            'threshold' => 'decimal:4',
            'details' => 'array',
            'notified_at' => 'datetime',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
    }
}
