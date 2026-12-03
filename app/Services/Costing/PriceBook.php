<?php

namespace App\Services\Costing;

use App\Actions\RecostUnpricedCalls;
use App\Models\LlmCall;
use App\Models\ModelPrice;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The editable per-model price table. Prices are versioned, never overwritten: a change
 * inserts a new row with an effective date, so a call is always costed against the row
 * that applied when it was made.
 */
class PriceBook
{
    public function __construct(
        private readonly CostCalculator $calculator,
        private readonly RecostUnpricedCalls $recost,
    ) {}

    public function priceFor(string $model, CarbonInterface $at): ?ModelPrice
    {
        return ModelPrice::query()
            ->where('model', $model)
            ->where('effective_from', '<=', $at)
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * Add a model or change its price from a given moment (default: now). Calls already
     * costed keep their stored cost. Calls that were logged before this model had any
     * price are costed now, against the price that applied when they were made.
     */
    public function set(
        string $model,
        string $inputPerMillion,
        string $outputPerMillion,
        ?CarbonInterface $effectiveFrom = null,
        ?int $userId = null,
        ?string $note = null,
    ): ModelPrice {
        $model = trim($model);
        $effectiveFrom ??= now();

        $price = DB::transaction(fn () => ModelPrice::query()->updateOrCreate(
            ['model' => $model, 'effective_from' => $effectiveFrom],
            [
                'input_per_million' => $inputPerMillion,
                'output_per_million' => $outputPerMillion,
                'note' => $note,
                'created_by' => $userId,
            ],
        ));

        $this->recost->handle($model);

        return $price;
    }

    /** Stamp price and cost onto a call, or leave both null while the model has no price. */
    public function apply(LlmCall $call): void
    {
        $price = $this->priceFor($call->model, $call->called_at);

        if ($price === null) {
            $call->model_price_id = null;
            $call->cost_usd = null;

            return;
        }

        $call->model_price_id = $price->id;
        $call->cost_usd = $this->calculator->cost(
            $call->prompt_tokens,
            $call->completion_tokens,
            (string) $price->input_per_million,
            (string) $price->output_per_million,
        );
    }
}
