<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CallFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'feature' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:ok,error'],
            'rating' => ['nullable', 'in:up,down,none'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ];
    }
}
