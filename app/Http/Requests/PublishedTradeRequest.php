<?php

namespace App\Http\Requests;

use App\Enums\TradeFlow;
use App\Models\Country;
use App\Models\CountryAlias;
use App\Models\Source;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/** Berbeda dari halaman web, filter yang salah di sini ditolak: program tidak akan sadar filternya diabaikan. */
class PublishedTradeRequest extends FormRequest
{
    private const DEFAULT_PER_PAGE = 25;

    /** @var array<string, ?int> */
    private array $countryIds = [];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reporter' => ['nullable', 'string', 'max:100', $this->countryRule()],
            'partner' => ['nullable', 'string', 'max:100', $this->countryRule()],
            'year' => ['nullable', 'integer', 'between:1900,2100'],
            'hs_code' => ['nullable', 'string', 'regex:/^\d{2}(\d{2})?$/'],
            'flow' => ['nullable', Rule::enum(TradeFlow::class)],
            'source' => ['nullable', 'string', 'exists:sources,code'],
            'page' => ['nullable', 'integer', 'between:1,1000000'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'hs_code.regex' => 'hs_code harus 2 digit (bab) atau 4 digit, misalnya 15 atau 1511.',
            'flow' => 'flow harus export atau import.',
        ];
    }

    /** @return array<string, string> Pesan memakai nama parameternya sendiri. */
    public function attributes(): array
    {
        $names = array_keys($this->rules());

        return array_combine($names, $names);
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            // Salah ketik seperti "tahun=2024" jangan sampai diam-diam mengembalikan semua data.
            foreach (array_diff(array_keys($this->query()), array_keys($this->rules())) as $name) {
                $validator->errors()->add($name, 'Parameter tidak dikenal. Yang tersedia: '.implode(', ', array_keys($this->rules())).'.');
            }
        }];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Parameter tidak valid.',
            'errors' => $validator->errors(),
        ], 422));
    }

    /** @return array<string, mixed> Bentuk yang dipakai TradeListQuery. */
    public function filters(): array
    {
        $data = $this->validated();

        return array_filter([
            'reporter' => isset($data['reporter']) ? $this->countryId($data['reporter']) : null,
            'partner' => isset($data['partner']) ? $this->countryId($data['partner']) : null,
            'year' => $data['year'] ?? null,
            'hs_code' => $data['hs_code'] ?? null,
            'flow' => $data['flow'] ?? null,
            'source' => isset($data['source']) ? Source::where('code', $data['source'])->value('id') : null,
            // Data baru muncul di halaman terakhir, jadi halaman yang sedang ditelusuri tidak bergeser.
            'sort' => 'terlama',
        ], fn ($value) => $value !== null);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? self::DEFAULT_PER_PAGE);
    }

    private function countryRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (is_string($value) && $this->countryId($value) === null) {
                $fail("{$attribute} tidak dikenal. Pakai kode ISO tiga huruf atau nama negara, misalnya IDN atau Indonesia.");
            }
        };
    }

    private function countryId(string $input): ?int
    {
        return $this->countryIds[$input] ??= Country::where('iso3', $input)->value('id')
            ?? CountryAlias::where('alias', CountryAlias::normalize($input))->value('country_id');
    }
}
