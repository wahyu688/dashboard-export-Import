<?php

namespace App\Http\Requests;

use App\Enums\TradeFlow;
use App\Support\LocalName;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardRequest extends FormRequest
{
    /** Produk yang diketik tetapi tidak dikenali, supaya halaman bisa mengatakannya. */
    public ?string $unknownProduct = null;

    protected function prepareForValidation(): void
    {
        // Saran mengisi "0901 - Kopi"; yang dipakai hanya kodenya. Nama yang diketik utuh juga diterima.
        $product = $this->input('product');
        if (is_string($product) && $code = preg_match('/^\s*(\d+)/', $product, $match) ? $match[1] : LocalName::hsCode($product)) {
            $this->merge(['product' => $code]);
        }
    }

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
        if ($validator->errors()->has('product') && is_string($this->input('product'))) {
            $this->unknownProduct = $this->input('product');
        }
        $this->replace($this->except($validator->errors()->keys()));
    }

    /** @return array<string, string> */
    public function choices(): array
    {
        return array_filter($this->only(array_keys($this->rules())), fn ($value) => $value !== null && $value !== '');
    }
}
