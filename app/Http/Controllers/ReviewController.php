<?php

namespace App\Http\Controllers;

use App\Enums\VersionStatus;
use App\Exceptions\TradeRuleException;
use App\Models\ImportBatch;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Services\TradeRecordService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReviewController extends Controller
{
    /** Juga batas sekali putuskan: verifikator hanya memutuskan baris yang tampil di layarnya. */
    private const PER_PAGE = 100;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $pending = fn () => TradeRecordVersion::query()->pending();

        return view('reviews.index', [
            'filters' => $filters,
            'versions' => $pending()
                ->with(['record.partner', 'record.product', 'record.source', 'base', 'submitter', 'batch'])
                ->when(($filters['usulan'] ?? null) === 'baru', fn (Builder $query) => $query->whereNull('base_version_id'))
                ->when(($filters['usulan'] ?? null) === 'revisi', fn (Builder $query) => $query->whereNotNull('base_version_id'))
                ->when($filters['pengaju'] ?? null, fn (Builder $query, $id) => $query->where('submitted_by', $id))
                ->when($filters['file'] ?? null, fn (Builder $query, $id) => $query->where('import_batch_id', $id))
                ->orderBy('submitted_at')->orderBy('id')
                ->paginate(self::PER_PAGE)->withQueryString(),
            'submitters' => User::whereIn('id', $pending()->select('submitted_by'))->orderBy('name')->pluck('name', 'id'),
            'batches' => ImportBatch::whereIn('id', $pending()->select('import_batch_id'))->latest('id')->pluck('filename', 'id'),
        ]);
    }

    public function show(Request $request, TradeRecordVersion $version): View|RedirectResponse
    {
        if ($version->status !== VersionStatus::Pending) {
            return redirect()->route('trades.show', $version->trade_record_id)
                ->with('warning', "Usulan ini sudah diperiksa oleh {$version->reviewer->name}.");
        }

        $version->load(['record.reporter', 'record.partner', 'record.product', 'record.source', 'base', 'submitter', 'batch']);
        $record = $version->record;

        return view('reviews.show', [
            'version' => $version,
            'record' => $record,
            'filters' => $this->filters($request),
            // Tahun dan sumber lain untuk perdagangan yang sama, supaya angka janggal mudah terlihat.
            'comparisons' => DB::table('published_trades')
                ->where($record->only(['reporter_id', 'partner_id', 'product_id']))
                ->where('flow', $record->flow->value)
                ->where('trade_record_id', '<>', $record->id)
                ->orderByDesc('year')->orderBy('source')
                ->get(['year', 'source', 'value_usd']),
            'earlierRejections' => $record->versions()->with('reviewer')->where('status', VersionStatus::Rejected)->get(),
        ]);
    }

    public function approve(Request $request, TradeRecordService $service): RedirectResponse
    {
        $request->validate($this->selectionRules());

        return $this->decide($request, 'disetujui dan langsung terbit',
            fn (TradeRecordVersion $version) => $service->approve($version, $request->user()));
    }

    public function reject(Request $request, TradeRecordService $service): RedirectResponse
    {
        $data = $request->validate([...$this->selectionRules(), 'reason' => ['required', 'string', 'max:500']]);

        return $this->decide($request, 'ditolak',
            fn (TradeRecordVersion $version) => $service->reject($version, $request->user(), $data['reason']));
    }

    /** Setiap data diputuskan sendiri-sendiri: satu yang gagal tidak membatalkan yang lain. */
    private function decide(Request $request, string $outcome, callable $review): RedirectResponse
    {
        $done = 0;
        $skipped = [];

        foreach (TradeRecordVersion::whereKey($request->input('ids'))->orderBy('id')->get() as $version) {
            try {
                $review($version);
                $done++;
            } catch (TradeRuleException $e) {
                $skipped[] = $e->getMessage();
            }
        }

        $redirect = redirect()->route('reviews.index', $this->filters($request));
        if ($done) {
            $redirect->with('success', "{$done} data {$outcome}.");
        }
        if ($skipped) {
            $redirect->with('warning', count($skipped).' data dilewati. '.implode(' ', array_unique($skipped)));
        }

        return $redirect;
    }

    /** @return array<string, list<string>> */
    private function selectionRules(): array
    {
        return [
            'ids' => ['required', 'array', 'max:'.self::PER_PAGE],
            'ids.*' => ['integer', 'distinct', 'exists:trade_record_versions,id'],
        ];
    }

    /** @return array<string, string|int> Dibawa terus di URL supaya antrean tetap tersaring setelah memutuskan. */
    private function filters(Request $request): array
    {
        return array_filter([
            'usulan' => in_array($request->query('usulan'), ['baru', 'revisi'], true) ? $request->query('usulan') : null,
            'pengaju' => filter_var($request->query('pengaju'), FILTER_VALIDATE_INT) ?: null,
            'file' => filter_var($request->query('file'), FILTER_VALIDATE_INT) ?: null,
        ]);
    }
}
