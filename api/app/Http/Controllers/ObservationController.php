<?php

namespace App\Http\Controllers;

use App\Catalog\PriceWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ObservationController extends Controller
{
    // A collector can report prices only for mappings approved in advance.
    public function __invoke(Request $request, string $slug): array
    {
        $store = DB::table('stores')->where('slug', $slug)->where('active', true)->where('demo', config('catalog.demo'))->first();
        abort_unless($store && $store->token_hash && $request->bearerToken() &&
            hash_equals($store->token_hash, hash('sha256', $request->bearerToken())), 401);
        $data = $request->validate([
            'external_key' => 'required|string|max:120', 'sku' => 'required|string|max:90', 'currency' => 'required|in:BDT',
            'observed_at' => 'required|date_format:Y-m-d\TH:i:s\Z|before_or_equal:now', 'in_stock' => 'required|boolean',
            'price_minor' => 'required|integer|min:1|max:100000000000', 'delivery_minor' => 'present|nullable|integer|min:0|max:100000000',
        ]);

        abort_unless(DB::table('offers')->where('store_id',$store->id)->where('external_key',$data['external_key'])->where('purchase_type','external')->exists(),404);
        return app(PriceWriter::class)->record($store, $data);
    }
}
