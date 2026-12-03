<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\CallRules;
use Illuminate\Foundation\Http\FormRequest;

class BatchIngestRequest extends FormRequest
{
    use CallRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['calls' => ['required', 'array', 'min:1', 'max:'.config('dashboard.max_batch')]]
            + $this->callRules('calls.*.');
    }
}
