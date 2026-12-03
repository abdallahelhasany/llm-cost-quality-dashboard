<?php

namespace App\Services\Ingest;

use App\Models\LlmCall;
use App\Services\Costing\PriceBook;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class CallIngestor
{
    public function __construct(private readonly PriceBook $prices) {}

    /**
     * Log one model call and cost it. When external_id is given the call is idempotent:
     * resending the same id returns the stored call instead of logging it twice.
     *
     * @param  array<string, mixed>  $data  Already validated input.
     * @return array{0: LlmCall, 1: bool} The call and whether it was created by this request.
     */
    public function ingest(array $data): array
    {
        $externalId = $data['external_id'] ?? null;

        if ($externalId !== null && ($existing = LlmCall::query()->where('external_id', $externalId)->first())) {
            return [$existing, false];
        }

        try {
            $call = DB::transaction(function () use ($data) {
                $call = new LlmCall([
                    'external_id' => $data['external_id'] ?? null,
                    'model' => trim($data['model']),
                    'feature' => trim($data['feature']),
                    'prompt_tokens' => (int) $data['prompt_tokens'],
                    'completion_tokens' => (int) $data['completion_tokens'],
                    'latency_ms' => (int) $data['latency_ms'],
                    'errored' => (bool) ($data['errored'] ?? false),
                    'error_message' => $data['error_message'] ?? null,
                    'called_at' => isset($data['occurred_at']) ? CarbonImmutable::parse($data['occurred_at'])->utc() : now(),
                ]);

                $this->prices->apply($call);
                $call->save();

                return $call;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two requests with the same external_id raced; the other one won.
            return [LlmCall::query()->where('external_id', $externalId)->firstOrFail(), false];
        }

        return [$call, true];
    }

    /**
     * Log several calls atomically: either every call is stored or none is.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{0: LlmCall, 1: bool}>
     */
    public function ingestMany(array $rows): array
    {
        return DB::transaction(fn () => array_map(fn (array $row) => $this->ingest($row), $rows));
    }
}
