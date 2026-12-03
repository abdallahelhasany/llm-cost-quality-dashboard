<?php

namespace App\Http\Requests;

use App\Enums\AlertType;
use App\Models\AlertRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AlertRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $rule = $this->route('rule');

        return $rule ? $this->user()->can('update', $rule) : $this->user()->can('create', AlertRule::class);
    }

    public function rules(): array
    {
        $isQuality = $this->input('type') === AlertType::QualityFloor->value;

        return [
            'type' => ['required', Rule::enum(AlertType::class)],
            'feature' => [$isQuality ? 'nullable' : 'required', 'string', 'max:120'],
            'threshold' => ['required', 'numeric', 'min:0', $isQuality ? 'max:100' : 'max:100000000'],
            'min_signals' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'notify_email' => ['nullable', 'email', 'max:190'],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['enabled' => $this->boolean('enabled'), 'feature' => $this->filled('feature') ? trim($this->input('feature')) : null]);
    }
}
