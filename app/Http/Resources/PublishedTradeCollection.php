<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class PublishedTradeCollection extends ResourceCollection
{
    public $collects = PublishedTradeResource::class;

    /** Bawaan Laravel menyertakan label tombol HTML yang tidak berguna untuk API. */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return [
            'meta' => [
                'page' => $paginated['current_page'],
                'per_page' => $paginated['per_page'],
                'total' => $paginated['total'],
                'last_page' => $paginated['last_page'],
            ],
            'links' => $default['links'],
        ];
    }
}
