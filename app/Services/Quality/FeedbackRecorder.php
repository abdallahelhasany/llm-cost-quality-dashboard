<?php

namespace App\Services\Quality;

use App\Enums\FeedbackSource;
use App\Models\CallFeedback;
use App\Models\LlmCall;

class FeedbackRecorder
{
    /**
     * Record a verdict on a call. One verdict per call, source and evaluator: sending
     * another replaces the first, so a changed thumb does not count twice.
     */
    public function record(LlmCall $call, FeedbackSource $source, bool $passed, string $evaluator, ?string $note = null): CallFeedback
    {
        return CallFeedback::query()->updateOrCreate(
            ['llm_call_id' => $call->id, 'source' => $source->value, 'evaluator' => $evaluator],
            ['passed' => $passed, 'note' => $note],
        );
    }
}
