<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreModelPriceRequest;
use App\Models\LlmCall;
use App\Models\ModelPrice;
use App\Services\Costing\PriceBook;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ModelPriceController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', ModelPrice::class);

        $prices = ModelPrice::query()->orderBy('model')->orderByDesc('effective_from')->get()->groupBy('model');

        return view('prices.index', [
            'prices' => $prices,
            'unpricedModels' => LlmCall::query()->whereNull('model_price_id')->toBase()
                ->selectRaw('model, COUNT(*) AS calls')->groupBy('model')->orderBy('model')->get(),
            'callCounts' => LlmCall::query()->toBase()->selectRaw('model, COUNT(*) AS calls')->groupBy('model')->pluck('calls', 'model'),
        ]);
    }

    public function store(StoreModelPriceRequest $request, PriceBook $book): RedirectResponse
    {
        $data = $request->validated();

        $book->set(
            $data['model'],
            (string) $data['input_per_million'],
            (string) $data['output_per_million'],
            isset($data['effective_from']) ? CarbonImmutable::parse($data['effective_from']) : null,
            $request->user()->id,
            $data['note'] ?? null,
        );

        return redirect()->route('prices.index')->with('status', "Price saved for {$data['model']}. New calls use it from its effective date; costed calls keep the price they were costed with.");
    }
}
