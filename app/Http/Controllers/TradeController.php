<?php

namespace App\Http\Controllers;

use App\Enums\SubmissionResult;
use App\Enums\TradeFlow;
use App\Http\Requests\StoreTradeRequest;
use App\Http\Requests\TradeFilterRequest;
use App\Models\ActivityLog;
use App\Models\Country;
use App\Models\Product;
use App\Models\Source;
use App\Models\TradeRecord;
use App\Services\TradeListQuery;
use App\Services\TradeRecordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TradeController extends Controller
{
    public function index(TradeFilterRequest $request, TradeListQuery $list): View
    {
        $filters = $request->filters();
        $seesAll = Gate::allows('view-unpublished');
        $visible = fn () => TradeRecord::query()->unless($seesAll, fn ($query) => $query->whereNotNull('published_version_id'));

        return view('trades.index', [
            'records' => $list->build($filters, $seesAll)->paginate(25)->withQueryString(),
            'filters' => $filters,
            'seesAll' => $seesAll,
            'partners' => Country::whereIn('id', $visible()->select('partner_id')->distinct())->get()->sortBy('label')->pluck('label', 'id'),
            'years' => $visible()->distinct()->orderByDesc('year')->pluck('year'),
            'sources' => Source::orderBy('name')->get()->pluck('label', 'id'),
        ]);
    }

    public function create(): View
    {
        return view('trades.create', [
            'countries' => Country::all()->sortBy('label')->pluck('label', 'id'),
            'sources' => Source::orderBy('id')->pluck('name', 'id'),
            'products' => Product::orderBy('hs_code')->get(['hs_code', 'name']),
            'flows' => TradeFlow::cases(),
            'indonesiaId' => Country::where('iso3', config('trade.reporter_iso3'))->value('id'),
        ]);
    }

    public function store(StoreTradeRequest $request, TradeRecordService $service): RedirectResponse
    {
        $key = $request->tradeKey();
        $value = $request->valueUsd();
        $check = $service->check($key, $value);

        if ($check->result === SubmissionResult::New) {
            // checkBase: bila data ini terbit di sela-sela pemeriksaan, jangan diam-diam jadi revisi.
            $check = $service->submit($key, $value, $request->user(), note: $request->validated('note'), checkBase: true);
            if ($check->result === SubmissionResult::New) {
                return redirect()->route('trades.show', $check->version->trade_record_id)
                    ->with('success', 'Data tersimpan dan menunggu verifikasi.');
            }
        }

        // Data yang sudah ada tidak langsung direvisi: operator harus melihat nilai lamanya dulu.
        return back()->withInput()->with('existing', [
            'result' => $check->result->value,
            'message' => $check->message,
            'record_id' => $check->version?->trade_record_id,
            'value' => $value,
        ]);
    }

    public function show(TradeRecord $record): View
    {
        $record->load(['reporter', 'partner', 'product', 'source', 'publishedVersion', 'versions.submitter', 'versions.reviewer', 'latestVersion']);

        return view('trades.show', [
            'record' => $record,
            'logs' => ActivityLog::with('user')->where('subject_type', 'trade_record_versions')
                ->whereIn('subject_id', $record->versions->modelKeys())->orderByDesc('id')->get(),
        ]);
    }
}
