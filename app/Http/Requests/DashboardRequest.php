<?php

namespace App\Http\Requests;

use App\Enums\TradeFlow;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'year' => ['nullable', 'integer', 'between:1900,2100'],
            'product' => ['nullable', 'string', 'exists:products,hs_code'],
            'source' => ['nullable', 'string', 'exists:sources,code'],
            // Jenis untuk peringkat produk; tidak memengaruhi panel lain.
            'flow' => ['nullable', Rule::enum(TradeFlow::class)],
            // Data yang dibandingkan antar sumber.
            'compare' => ['nullable', 'integer'],
        ];
    }

    /** Pilihan yang rusak di URL diabaikan dan memakai bawaan, sama seperti di daftar data. */
    protected function failedValidation(Validator $validator): void
    {
        $this->replace($this->except($validator->errors()->keys()));
    }

    /** @return array<string, string> */
    public function choices(): array
    {
        return array_filter($this->only(array_keys($this->rules())), fn ($value) => $value !== null && $value !== '');
    }
}
