<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LlmCall extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'called_at' => 'datetime',
            'errored' => 'boolean',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'latency_ms' => 'integer',
            'cost_usd' => 'decimal:8',
        ];
    }

    public function price(): BelongsTo
    {
        return $this->belongsTo(ModelPrice::class, 'model_price_id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(CallFeedback::class);
    }

    public function totalTokens(): int
    {
        return $this->prompt_tokens + $this->completion_tokens;
    }
}
