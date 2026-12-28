<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScraperImportController extends Controller
{
    public function __invoke(Request $request)
    {
        $token = (string) config('services.costbd_scraper.token');
        abort_if($token === '' || !hash_equals($token, (string) $request->bearerToken()), 401);
        $data = $request->validate([
            'records' => 'required|array|min:1|max:100',
            'records.*.source_id' => 'required|integer|min:1',
            'records.*.product_id' => 'required|integer|min:1',
            'records.*.offer_id' => 'required|integer|min:1',
            'records.*.external_id' => 'required|string|max:1000',
            'records.*.name' => 'required|string|max:500',
            'records.*.store' => 'required|string|max:255',
            'records.*.price' => 'required|numeric|min:0|max:999999999',
            'records.*.currency' => 'required|string|size:3|regex:/^[A-Z]{3}$/',
            'records.*.url' => 'required|url:http,https|max:2048',
            'records.*.brand' => 'nullable|string|max:255',
            'records.*.model' => 'nullable|string|max:255',
            'records.*.gtin' => 'nullable|string|max:14',
            'records.*.category' => 'nullable|string|max:255',
            'records.*.variant' => 'present|array',
            'records.*.specifications' => 'sometimes|array',
            'records.*.availability' => 'nullable|string|max:100',
            'records.*.image_url' => 'nullable|url:http,https|max:2048',
            'records.*.updated_at' => 'nullable|date',
        ]);
        DB::transaction(function () use ($data) {
            foreach ($data['records'] as $record) {
                $identity = hash('sha256', json_encode([$record['source_id'], $record['external_id']], JSON_THROW_ON_ERROR));
                $payload = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $existing = DB::table('scraper_staging_offers')->where('identity', $identity)->lockForUpdate()->first();
                $payloadHash = hash('sha256', $payload);
                if ($existing && $existing->payload_hash === $payloadHash) continue;
                DB::table('scraper_staging_offers')->upsert([[
                    'identity' => $identity,
                    'scraper_source_id' => $record['source_id'],
                    'scraper_product_id' => $record['product_id'],
                    'scraper_offer_id' => $record['offer_id'],
                    'external_id' => $record['external_id'],
                    'name' => $record['name'],
                    'store' => $record['store'],
                    'price' => $record['price'],
                    'currency' => $record['currency'],
                    'payload' => $payload,
                    'payload_hash' => $payloadHash,
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]], ['identity'], ['scraper_source_id','scraper_product_id','scraper_offer_id','external_id','name','store','price','currency','payload','payload_hash','status','updated_at']);
            }
        });
        return response()->json(['accepted' => count($data['records'])]);
    }
}
