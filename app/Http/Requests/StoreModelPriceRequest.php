<?php

namespace App\Http\Requests;

use App\Models\ModelPrice;
use Illuminate\Foundation\Http\FormRequest;

class StoreModelPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ModelPrice::class);
    }

    public function rules(): array
    {
        return [
            'model' => ['required', 'string', 'max:120'],
            'input_per_million' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'output_per_million' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'effective_from' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
