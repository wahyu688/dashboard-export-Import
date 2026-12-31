<?php

namespace App\Http\Controllers;

use App\Enums\SubmissionResult;
use App\Exceptions\TradeRuleException;
use App\Models\ImportBatch;
use App\Services\UploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UploadController extends Controller
{
    public function __construct(private readonly UploadService $uploads) {}

    public function create(Request $request): View
    {
        return view('uploads.create', [
            'batches' => ImportBatch::where('user_id', $request->user()->id)->latest('id')->limit(10)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'extensions:csv,xls,xlsx']]);

        try {
            $batch = $this->uploads->preview($request->file('file'), $request->user());
        } catch (TradeRuleException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('uploads.show', $batch);
    }

    public function show(Request $request, ImportBatch $batch): View
    {
        $this->ensureOwner($request, $batch);
        $filter = SubmissionResult::tryFrom((string) $request->query('hasil'));

        return view('uploads.show', [
            'batch' => $batch,
            'filter' => $filter,
            'rows' => $batch->rows()->with(['partner', 'product', 'source'])
                ->when($filter, fn ($query) => $query->where('result', $filter))
                ->orderBy('id')->paginate(50)->withQueryString(),
        ]);
    }

    public function commit(Request $request, ImportBatch $batch): RedirectResponse
    {
        $this->ensureOwner($request, $batch);
        set_time_limit(120);

        try {
            $batch = $this->uploads->commit($batch, $request->user());
        } catch (TradeRuleException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('uploads.show', $batch)
            ->with('success', number_format($batch->new_rows + $batch->revision_rows, 0, ',', '.').' data terkirim dan menunggu verifikasi.');
    }

    public function destroy(Request $request, ImportBatch $batch): RedirectResponse
    {
        $this->ensureOwner($request, $batch);

        try {
            $this->uploads->discard($batch);
        } catch (TradeRuleException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('uploads.create')->with('success', 'Pratinjau dibatalkan. Tidak ada data yang tersimpan.');
    }

    private function ensureOwner(Request $request, ImportBatch $batch): void
    {
        abort_unless($batch->user_id === $request->user()->id, 404);
    }
}
