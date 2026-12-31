<?php

namespace App\Http\Controllers;

use App\Enums\TradeFlow;
use App\Http\Requests\DashboardRequest;
use App\Models\Product;
use App\Models\Source;
use App\Services\Ask\GeminiClient;
use App\Services\DashboardQuery;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(DashboardRequest $request, DashboardQuery $query, GeminiClient $ai): View
    {
        $choices = $request->choices();
        $source = isset($choices['source']) ? Source::firstWhere('code', $choices['source']) : $query->defaultSource();
        $product = isset($choices['product']) ? Product::firstWhere('hs_code', $choices['product']) : null;
        $flow = TradeFlow::from($choices['flow'] ?? TradeFlow::Export->value);
        $years = $query->years($source);
        $year = $years->contains((int) ($choices['year'] ?? 0)) ? (int) $choices['year'] : $years->last();
        $comparisons = $query->comparisons($product);
        $comparison = $comparisons->firstWhere('id', (int) ($choices['compare'] ?? 0)) ?? $comparisons->first();

        return view('dashboard', [
            'choices' => $choices,
            'source' => $source,
            'sources' => Source::orderBy('id')->get()->pluck('label', 'code'),
            'product' => $product,
            'unknownProduct' => $request->unknownProduct,
            'products' => Product::orderBy('hs_code')->pluck('name', 'hs_code'),
            'flow' => $flow,
            'years' => $years,
            'year' => $year,
            ...($year ? $query->summary($source, $product, $years, $year) : ['yearly' => collect(), 'partners' => collect(), 'partner_count' => 0, 'last_approved' => null]),
            'topProducts' => $year ? $query->topProducts($source, $flow, $year) : collect(),
            'comparisons' => $comparisons,
            'comparison' => $comparison,
            'comparedValues' => $comparison ? $query->comparedValues($comparison) : collect(),
            'statusCounts' => $query->statusCounts(),
            'askReady' => $ai->isConfigured(),
        ]);
    }
}
