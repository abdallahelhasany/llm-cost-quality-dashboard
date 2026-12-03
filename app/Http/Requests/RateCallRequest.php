<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RateCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('rate', $this->route('call'));
    }

    public function rules(): array
    {
        return [
            'rating' => ['required', 'in:up,down'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
