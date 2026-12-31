<?php

namespace App\Http\Requests;

use App\Enums\TradeFlow;
use App\Models\Product;
use App\Services\TradeKey;
use App\Support\Usd;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTradeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Daftar pilihan mengisi "1511 - Palm oil ..."; yang dipakai hanya kodenya.
        $this->merge(['hs_code' => preg_match('/^\s*(\d+)/', (string) $this->input('hs_code'), $match) ? $match[1] : $this->input('hs_code')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reporter_id' => ['required', 'integer', 'exists:countries,id'],
            'partner_id' => ['required', 'integer', 'exists:countries,id'],
            'hs_code' => ['required', 'string', 'exists:products,hs_code'],
            'year' => ['required', 'integer', 'between:1990,'.now()->year],
            'flow' => ['required', Rule::enum(TradeFlow::class)],
            'source_id' => ['required', 'integer', 'exists:sources,id'],
            'value' => ['required', 'string', self::usdRule()],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public static function usdRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (Usd::parse($value) === null) {
                $fail('Nilai tidak terbaca. Contoh yang benar: 850000 atau 850.000,50.');
            }
        };
    }

    public function tradeKey(): TradeKey
    {
        $data = $this->validated();

        return new TradeKey(
            (int) $data['reporter_id'], (int) $data['partner_id'], Product::where('hs_code', $data['hs_code'])->value('id'),
            (int) $data['year'], TradeFlow::from($data['flow']), (int) $data['source_id'],
        );
    }

    public function valueUsd(): string
    {
        return Usd::parse($this->validated('value'));
    }
}
