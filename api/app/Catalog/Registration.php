<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

final class Registration
{
    /** Register manually reviewed mappings. Prices flow through the collector. */
    public function register(array $rows): int
    {
        if (config('catalog.demo')) {
            throw new RuntimeException('Use a dedicated non-demo database.');
        }
        if (! array_is_list($rows) || ! count($rows) || count($rows) > 500) {
            throw new RuntimeException('Supply 1–500 mappings.');
        }

        return DB::transaction(function () use ($rows) {
            $count = 0;
            foreach ($rows as $row) {
                $r = Validator::make($row, [
                    'category' => 'required|string|max:70', 'product' => 'required|string|max:110',
                    'brand' => 'required|string|max:60', 'description' => 'required|string|max:450',
                    'image' => ['required', 'regex:~^/images/[a-zA-Z0-9_-]+[.](webp|png|jpg)$~'],
                    'sku' => ['required', 'regex:/^[a-zA-Z0-9_-]{1,80}$/'],
                    'label' => 'required|string|max:130', 'feature' => 'required|string|max:120',
                    'store' => 'required|string|max:70', 'host' => 'required|string|max:180',
                    'external_key' => 'required|string|max:120', 'url' => 'required|url:https|max:2000',
                    'affiliate' => 'required|boolean',
                ])->validate();
                $parts = parse_url($r['url']);
                if (! filter_var($r['url'], FILTER_VALIDATE_URL) || ! filter_var($r['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                    || strtolower($parts['host'] ?? '') !== $r['host'] || isset($parts['user']) || isset($parts['port']) || str_contains($r['url'], chr(92))) {
                    throw new RuntimeException('Invalid URL or merchant hostname.');
                }
                $category = $this->entity('categories', $r['category'], ['image' => $r['image']], ['name']);
                $product = $this->entity('products', $r['product'], ['category_id' => $category, 'brand' => $r['brand'], 'image' => $r['image'],
                    'description' => $r['description'], 'published' => true, 'demo' => false, 'created_at' => now(), 'updated_at' => now()], ['name', 'category_id', 'brand', 'demo']);
                $store = $this->entity('stores', $r['store'], ['host' => $r['host'], 'active' => true, 'demo' => false], ['name', 'host', 'demo']);
                $v = DB::table('variants')->where('sku', $r['sku'])->first();
                if ($v && ($v->sku !== $r['sku'] || $v->product_id !== $product || $v->label !== $r['label'])) {
                    throw new RuntimeException('SKU conflicts with an existing mapping.');
                }
                $variant = $v?->id ?? DB::table('variants')->insertGetId(['sku' => $r['sku'], 'product_id' => $product,
                    'label' => $r['label'], 'specs' => json_encode(['Feature' => $r['feature'], 'Condition' => 'New'])]);
                $offer = DB::table('offers')->where('store_id', $store)->where('external_key', $r['external_key'])->first();
                if ($offer) {
                    if ($offer->variant_id !== $variant || $offer->url !== $r['url'] || $offer->external_key !== $r['external_key']) {
                        throw new RuntimeException('Offer mapping conflict.');
                    }

                    continue;
                }
                DB::table('offers')->insert(['store_id' => $store, 'variant_id' => $variant, 'external_key' => $r['external_key'],
                    'url' => $r['url'], 'affiliate' => $r['affiliate'], 'enabled' => true, 'in_stock' => false, 'price_minor' => 0,
                    'observed_at' => '2000-01-01 00:00:00', 'fresh_until' => '2000-01-01 00:00:00']);
                $count++;
            }

            return $count;
        });
    }

    private function entity(string $table, string $name, array $attributes, array $immutable): int
    {
        $slug = Str::slug($name);
        if (! $slug) {
            throw new RuntimeException('Supply a name with a URL-friendly transliteration.');
        }
        $record = DB::table($table)->where('slug', $slug)->first();
        $values = ['name' => $name, 'slug' => $slug] + $attributes;
        if (! $record) {
            return DB::table($table)->insertGetId($values);
        }
        foreach ($immutable as $key) {
            if ((string) $record->$key !== (string) (is_bool($values[$key]) ? (int) $values[$key] : $values[$key])) {
                throw new RuntimeException("Conflicting $table entry for $slug");
            }
        }

        return $record->id;
    }
}
