<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublishedTradeRequest;
use App\Http\Resources\PublishedTradeCollection;
use App\Http\Resources\PublishedTradeResource;
use App\Models\TradeRecord;
use App\Services\TradeListQuery;

class PublishedTradeController extends Controller
{
    public function index(PublishedTradeRequest $request, TradeListQuery $list): PublishedTradeCollection
    {
        $trades = $list->build($request->filters(), includeUnpublished: false)
            ->paginate($request->perPage())
            ->withQueryString();

        return new PublishedTradeCollection($trades);
    }

    public function show(int $id): PublishedTradeResource
    {
        return new PublishedTradeResource(
            TradeRecord::with(['reporter', 'partner', 'product', 'source', 'publishedVersion'])
                ->whereNotNull('published_version_id')->findOrFail($id)
        );
    }
}
