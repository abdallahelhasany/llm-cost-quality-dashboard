<?php

namespace App\Http\Controllers;

use App\Enums\FeedbackSource;
use App\Http\Requests\CallFilterRequest;
use App\Http\Requests\RateCallRequest;
use App\Models\LlmCall;
use App\Services\Quality\FeedbackRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CallController extends Controller
{
    public function index(CallFilterRequest $request): View
    {
        $this->authorize('viewAny', LlmCall::class);

        $calls = LlmCall::query()
            ->with('feedback')
            ->when($request->filled('feature'), fn ($q) => $q->where('feature', $request->input('feature')))
            ->when($request->filled('model'), fn ($q) => $q->where('model', $request->input('model')))
            ->when($request->input('status') === 'error', fn ($q) => $q->where('errored', true))
            ->when($request->input('status') === 'ok', fn ($q) => $q->where('errored', false))
            ->when($request->filled('from'), fn ($q) => $q->where('called_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('called_at', '<', $request->date('to')->startOfDay()->addDay()))
            ->when($request->input('rating') === 'up', fn ($q) => $q->whereHas('feedback', fn ($f) => $f->where('passed', true)))
            ->when($request->input('rating') === 'down', fn ($q) => $q->whereHas('feedback', fn ($f) => $f->where('passed', false)))
            ->when($request->input('rating') === 'none', fn ($q) => $q->whereDoesntHave('feedback'))
            ->orderByDesc('called_at')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('calls.index', [
            'calls' => $calls,
            'features' => LlmCall::query()->toBase()->distinct()->orderBy('feature')->pluck('feature'),
            'models' => LlmCall::query()->toBase()->distinct()->orderBy('model')->pluck('model'),
        ]);
    }

    public function show(LlmCall $call): View
    {
        $this->authorize('view', $call);

        return view('calls.show', ['call' => $call->load(['feedback', 'price'])]);
    }

    public function rate(RateCallRequest $request, LlmCall $call, FeedbackRecorder $recorder): RedirectResponse
    {
        $recorder->record(
            $call,
            FeedbackSource::Human,
            $request->validated('rating') === 'up',
            'user:'.$request->user()->id,
            $request->validated('note'),
        );

        return back()->with('status', 'Rating saved.');
    }
}
