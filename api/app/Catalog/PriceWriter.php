<?php

namespace App\Catalog;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class PriceWriter
{
    public function record(object $store, array $data): array
    {
        $at = CarbonImmutable::parse($data['observed_at']);

        return DB::transaction(function () use ($store, $data, $at) {
            $offer = DB::table('offers')->where('store_id', $store->id)->where('external_key', $data['external_key'])->lockForUpdate()->first();
            abort_unless($offer && $offer->external_key === $data['external_key'], 404);
            $sku = DB::table('variants')->where('id', $offer->variant_id)->value('sku');
            abort_unless($sku === CsvIdentity::publicSku($data['sku']), 409, 'Variant mismatch');
            $point = ['offer_id' => $offer->id, 'price_minor' => (int) $data['price_minor'], 'delivery_minor' => $data['delivery_minor'] === null ? null : (int) $data['delivery_minor'],
                'observed_at' => $at->toDateTimeString(), 'in_stock' => (int) $data['in_stock']];
            $prior = DB::table('price_observations')->where('offer_id', $offer->id)->where('observed_at', $point['observed_at'])->first();
            if ($prior) {
                foreach (['price_minor', 'delivery_minor', 'in_stock'] as $field) {
                    abort_if($point[$field] !== $prior->$field, 409, 'Conflicting observation');
                }

                return ['status' => 'duplicate'];
            }
            DB::table('price_observations')->insert($point);
            if ($point['observed_at'] <= $offer->observed_at) {
                return ['status' => 'historical'];
            }
            unset($point['offer_id']);
            // Use the lowest in-stock observation over the previous 30 full UTC days.
            // Three separate days of evidence are required before showing a saving.
            if ($point['price_minor'] !== $offer->price_minor) {
                $priorWindow = DB::table('price_observations')->where('offer_id', $offer->id)
                    ->where('in_stock', true)->where('observed_at', '>=', $at->startOfDay()->subDays(30))
                    ->where('observed_at', '<', $at->startOfDay())
                    ->selectRaw('min(price_minor) as baseline, count(distinct date(observed_at)) as days_seen')->first();
                $drop = $priorWindow->days_seen >= 3 && $priorWindow->baseline > $point['price_minor'];
                $point['reference_minor'] = $drop ? $priorWindow->baseline : null;
                $point['deal_ends_at'] = $drop ? $at->addDays(7) : null;
            }
            DB::table('offers')->where('id', $offer->id)->update($point + ['fresh_until' => $at->addMinutes($store->fresh_minutes)]);

            return ['status' => 'updated'];
        }, 3);
    }
}
