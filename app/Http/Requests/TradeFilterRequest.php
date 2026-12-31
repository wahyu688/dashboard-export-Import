<?php

namespace App\Http\Requests;

use App\Enums\TradeFlow;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TradeFilterRequest extends FormRequest
{
    public const SORTS = ['terbaru', 'nilai_desc', 'nilai_asc', 'tahun_desc', 'tahun_asc', 'hs'];

    public const STATUSES = ['terbit', 'pending', 'ditolak'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'partner' => ['nullable', 'integer'],
            'year' => ['nullable', 'integer'],
            'flow' => ['nullable', Rule::enum(TradeFlow::class)],
            'source' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'sort' => ['nullable', Rule::in(self::SORTS)],
        ];
    }

    /** Filter yang rusak di URL diabaikan, bukan membuat halaman daftar gagal dibuka. */
    protected function failedValidation(Validator $validator): void
    {
        $this->replace($this->except($validator->errors()->keys()));
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return array_filter($this->only(array_keys($this->rules())), fn ($value) => $value !== null && $value !== '');
    }
}
