<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\CallRules;
use Illuminate\Foundation\Http\FormRequest;

class IngestCallRequest extends FormRequest
{
    use CallRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->callRules();
    }
}
