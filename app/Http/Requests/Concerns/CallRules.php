<?php

namespace App\Http\Requests\Concerns;

trait CallRules
{
    /** @return array<string, array<int, mixed>> */
    protected function callRules(string $prefix = ''): array
    {
        return [
            $prefix.'external_id' => ['nullable', 'string', 'max:100'],
            $prefix.'model' => ['required', 'string', 'max:120'],
            $prefix.'feature' => ['required', 'string', 'max:120'],
            $prefix.'prompt_tokens' => ['required', 'integer', 'min:0', 'max:100000000'],
            $prefix.'completion_tokens' => ['required', 'integer', 'min:0', 'max:100000000'],
            $prefix.'latency_ms' => ['required', 'integer', 'min:0', 'max:3600000'],
            $prefix.'errored' => ['sometimes', 'boolean'],
            $prefix.'error_message' => ['nullable', 'string', 'max:500'],
            $prefix.'occurred_at' => ['nullable', 'date', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
        ];
    }
}
