<?php

namespace App\Http\Requests;

use App\Services\Reporting\Period;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::in(array_keys(Period::KEYS))],
            'from' => ['required_if:period,custom', 'nullable', 'date'],
            'to' => ['required_if:period,custom', 'nullable', 'date', 'after_or_equal:from'],
            'feature' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($this->input('period') === 'custom' && $this->filled('from') && $this->filled('to')
                && CarbonImmutable::parse($this->input('from'))->diffInDays(CarbonImmutable::parse($this->input('to'))) > 365) {
                $validator->errors()->add('to', 'A custom range can span at most 366 days.');
            }
        }];
    }

    public function period(): Period
    {
        return Period::resolve($this->input('period', '30d'), CarbonImmutable::now(), $this->input('from'), $this->input('to'));
    }
}
