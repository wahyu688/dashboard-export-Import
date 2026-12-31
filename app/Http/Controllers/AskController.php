<?php

namespace App\Http\Controllers;

use App\Exceptions\AiUnavailableException;
use App\Models\AiQuestion;
use App\Models\Source;
use App\Services\Ask\AnswerQuery;
use App\Services\Ask\GeminiClient;
use App\Services\Ask\QuestionReader;
use App\Services\Ask\TradeQuestion;
use App\Services\DashboardQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AskController extends Controller
{
    private const RECENT = 5;

    public function __construct(private DashboardQuery $data, private GeminiClient $ai) {}

    public function create(Request $request): View
    {
        return $this->page($request);
    }

    public function store(Request $request, QuestionReader $reader): RedirectResponse
    {
        $input = $request->validate([
            'question' => ['required', 'string', 'min:5', 'max:300'],
            'source' => ['nullable', 'string', 'exists:sources,code'],
        ], attributes: ['question' => 'pertanyaan', 'source' => 'sumber']);
        $source = filled($input['source'] ?? null) ? Source::firstWhere('code', $input['source']) : $this->data->defaultSource();

        try {
            ['result' => $result, 'form' => $form] = $reader->read($input['question'], $source);
        } catch (AiUnavailableException $error) {
            return to_route('ask.create', ['source' => $source->code])->withInput()->withErrors(['question' => $error->getMessage()]);
        }

        $question = AiQuestion::create([
            'user_id' => $request->user()->id,
            'question' => $input['question'],
            'model' => config('services.gemini.model'),
            'form' => $form,
            'query' => $result instanceof TradeQuestion ? $result->toArray() : null,
            'reason' => $result instanceof TradeQuestion ? null : $result,
        ]);

        return to_route('ask.show', $question);
    }

    /** Angkanya dihitung saat dibuka, jadi pertanyaan lama pun memakai data terbit terbaru. */
    public function show(Request $request, AiQuestion $question, AnswerQuery $answers): View
    {
        abort_unless($question->user_id === $request->user()->id, 404);
        $query = $question->tradeQuestion();

        return $this->page($request, [
            'asked' => $question,
            'answer' => $query ? $answers->answer($query) : null,
            'source' => $query ? Source::find($query->sourceId) : $this->data->defaultSource(),
        ]);
    }

    /** @param array<string, mixed> $data */
    private function page(Request $request, array $data = []): View
    {
        return view('ask', [
            'asked' => null,
            'answer' => null,
            'source' => Source::firstWhere('code', $request->query('source')) ?? $this->data->defaultSource(),
            'sources' => Source::orderBy('id')->get()->pluck('label', 'code'),
            'ready' => $this->ai->isConfigured(),
            'recent' => AiQuestion::where('user_id', $request->user()->id)->latest('id')->limit(self::RECENT)->get(['id', 'question']),
            ...$data,
        ]);
    }
}
