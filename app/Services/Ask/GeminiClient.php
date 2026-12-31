<?php

namespace App\Services\Ask;

use App\Exceptions\AiUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Satu-satunya tempat yang menghubungi Gemini (Interactions API). Yang dikirim hanya teks pertanyaan
 * dan petunjuk pengisian, tidak ada angka dari database maupun data pengguna.
 *
 * @see https://aistudio.google.com/docs/structured-output
 */
class GeminiClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.gemini.key'));
    }

    /**
     * @param  array<string, mixed>  $schema  JSON Schema untuk jawabannya.
     * @return array<string, mixed>
     *
     * @throws AiUnavailableException
     */
    public function fill(string $instruction, string $input, array $schema): array
    {
        if (! $this->isConfigured()) {
            throw new AiUnavailableException('Fitur ini belum aktif karena GEMINI_API_KEY belum diisi.');
        }

        try {
            $response = Http::baseUrl(config('services.gemini.url'))
                ->withHeaders(['x-goog-api-key' => config('services.gemini.key'), 'Api-Revision' => '2026-05-20'])
                ->connectTimeout(5)->timeout(20)
                // Hanya gangguan sesaat yang dicoba lagi. Batas pemakaian (429) tidak akan pulih dalam sedetik.
                ->retry(2, 700, fn ($error) => $error instanceof ConnectionException
                    || ($error instanceof RequestException && $error->response->serverError()))
                ->post('/interactions', [
                    'model' => config('services.gemini.model'),
                    'system_instruction' => $instruction,
                    'input' => $input,
                    'store' => false,
                    'generation_config' => ['thinking_level' => 'low', 'max_output_tokens' => 2048],
                    'response_format' => ['type' => 'text', 'mime_type' => 'application/json', 'schema' => $schema],
                ]);
        } catch (RequestException $error) {
            Log::warning('Gemini menolak permintaan', ['status' => $error->response->status(), 'pesan' => $error->response->json('error.message')]);

            throw new AiUnavailableException(match ($error->response->status()) {
                429 => 'Batas pemakaian layanan AI sedang habis. Coba lagi beberapa menit lagi.',
                400, 401, 403, 404 => 'Layanan AI menolak permintaan. Periksa GEMINI_API_KEY dan GEMINI_MODEL.',
                default => 'Layanan AI sedang terganggu. Coba lagi sebentar lagi.',
            }, previous: $error);
        } catch (ConnectionException $error) {
            throw new AiUnavailableException('Layanan AI tidak bisa dihubungi. Coba lagi sebentar lagi.', previous: $error);
        }

        $text = collect($response->json('steps'))->where('type', 'model_output')
            ->flatMap(fn (array $step) => $step['content'] ?? [])->where('type', 'text')->implode('text', '');
        $form = json_decode($text, true);

        if ($response->json('status') !== 'completed' || ! is_array($form)) {
            Log::warning('Jawaban Gemini tidak terbaca', ['status' => $response->json('status')]);

            throw new AiUnavailableException('Jawaban layanan AI tidak terbaca. Coba lagi.');
        }

        return $form;
    }
}
