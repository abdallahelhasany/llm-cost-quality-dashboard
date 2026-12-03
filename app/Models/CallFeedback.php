<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallFeedback extends Model
{
    protected $table = 'call_feedback';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['passed' => 'boolean'];
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(LlmCall::class, 'llm_call_id');
    }
}
