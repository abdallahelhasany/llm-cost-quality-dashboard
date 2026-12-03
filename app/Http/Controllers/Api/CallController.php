<?php

namespace App\Http\Controllers\Api;

use App\Enums\FeedbackSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BatchIngestRequest;
use App\Http\Requests\Api\FeedbackRequest;
use App\Http\Requests\Api\IngestCallRequest;
use App\Models\LlmCall;
use App\Services\Ingest\CallIngestor;
use App\Services\Quality\FeedbackRecorder;
use Illuminate\Http\JsonResponse;

class CallController extends Controller
{
    public function store(IngestCallRequest $request, CallIngestor $ingestor): JsonResponse
    {
        [$call, $created] = $ingestor->ingest($request->validated());

        return response()->json($this->payload($call, $created), $created ? 201 : 200);
    }

    public function batch(BatchIngestRequest $request, CallIngestor $ingestor): JsonResponse
    {
        $results = $ingestor->ingestMany($request->validated('calls'));

        return response()->json([
            'accepted' => count($results),
            'created' => collect($results)->where(1, true)->count(),
            'calls' => array_map(fn (array $r) => $this->payload($r[0], $r[1]), $results),
        ], 201);
    }

    public function feedback(FeedbackRequest $request, LlmCall $call, FeedbackRecorder $recorder): JsonResponse
    {
        $source = FeedbackSource::from($request->validated('source'));

        $feedback = $recorder->record(
            $call,
            $source,
            (bool) $request->validated('passed'),
            $source === FeedbackSource::Eval ? (string) $request->validated('evaluator') : 'api',
            $request->validated('note'),
        );

        return response()->json([
            'call_id' => $call->id,
            'source' => $feedback->source,
            'evaluator' => $feedback->evaluator,
            'passed' => $feedback->passed,
        ], 201);
    }

    /** @return array<string, mixed> */
    private function payload(LlmCall $call, bool $created): array
    {
        return [
            'id' => $call->id,
            'created' => $created,
            'model' => $call->model,
            'feature' => $call->feature,
            'cost_usd' => $call->cost_usd,
            'priced' => $call->model_price_id !== null,
            'called_at' => $call->called_at->toIso8601String(),
        ];
    }
}
