<?php

namespace App\Actions;

use App\Models\LlmCall;
use App\Services\Costing\PriceBook;

/**
 * Costs calls that were logged before their model had a price. Calls that already have a
 * cost are never touched, which is what keeps history on the price that applied at the time.
 */
class RecostUnpricedCalls
{
    public function handle(?string $model = null): int
    {
        // Resolved lazily: PriceBook depends on this action.
        $book = app(PriceBook::class);
        $count = 0;

        LlmCall::query()
            ->whereNull('model_price_id')
            ->when($model !== null, fn ($q) => $q->where('model', $model))
            ->chunkById(500, function ($calls) use ($book, &$count) {
                foreach ($calls as $call) {
                    $book->apply($call);

                    if ($call->model_price_id !== null) {
                        $call->save();
                        $count++;
                    }
                }
            });

        return $count;
    }
}
