<?php

namespace App\Http\Controllers;

use App\Enums\VersionStatus;
use App\Http\Requests\StoreTradeRequest;
use App\Models\TradeRecord;
use App\Services\TradeKey;
use App\Services\TradeRecordService;
use App\Support\Usd;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RevisionController extends Controller
{
    public function create(Request $request, TradeRecord $record): View|RedirectResponse
    {
        $record->load(['reporter', 'partner', 'product', 'source', 'publishedVersion', 'latestVersion']);

        if ($record->latestVersion?->status === VersionStatus::Pending) {
            return redirect()->route('trades.show', $record)->with('warning', 'Masih ada usulan yang menunggu verifikasi untuk data ini.');
        }

        return view('trades.revise', [
            'record' => $record,
            'proposed' => Usd::parse($request->query('nilai')),
        ]);
    }

    public function store(Request $request, TradeRecord $record, TradeRecordService $service): RedirectResponse
    {
        $data = $request->validate([
            'value' => ['required', 'string', StoreTradeRequest::usdRule()],
            'note' => ['required', 'string', 'max:500'],
            'base_version_id' => ['nullable', 'integer'],
        ]);

        $submission = $service->submit(
            new TradeKey($record->reporter_id, $record->partner_id, $record->product_id, $record->year, $record->flow, $record->source_id),
            Usd::parse($data['value']),
            $request->user(),
            baseVersionId: isset($data['base_version_id']) ? (int) $data['base_version_id'] : null,
            note: $data['note'],
            checkBase: true,
        );

        if (! $submission->result->isSubmittable()) {
            return back()->withInput()->withErrors(['value' => $submission->message]);
        }

        return redirect()->route('trades.show', $record)->with('success', 'Usulan terkirim. Nilai yang berlaku tidak berubah sampai disetujui.');
    }
}
