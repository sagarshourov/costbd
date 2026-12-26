<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class CatalogCsv
{
    public const FIELDS = 'product_id,name,brand,model,gtin,variant,category,specifications,offer_id,source_id,external_id,store,url,price,currency,availability,image_url,updated_at';

    public function __construct(private CatalogReferences $references, private PriceWriter $writer, private bool $hasKeys = true) {}

    public function process(array $row, bool $preview): array
    {
        $v = Validator::make($row, [
            'name' => 'required|string|max:100', 'brand' => 'required|string|max:255',
            'category' => 'required|string|max:800', 'store' => 'required|string|max:255',
            'category_id' => 'nullable|integer|min:1', 'brand_id' => 'nullable|integer|min:1', 'store_id' => 'nullable|integer|min:1',
            'model' => 'required|string|max:120', 'variant' => 'required|string|json',
            'specifications' => 'nullable|string|json', 'gtin' => 'nullable|string|max:50',
            'external_id' => ['required', 'string', 'regex:/^[a-zA-Z0-9_.:-]{1,115}$/D'],
            'url' => 'required|string|max:2000', 'image_url' => 'nullable|string|max:255',
            'currency' => 'required|in:BDT', 'price' => ['required', 'regex:/^\d{1,10}(?:\.\d{1,2}0*)?$/D'],
            'availability' => 'required|in:in_stock,out_of_stock,unknown',
            'updated_at' => 'required|date_format:Y-m-d H:i:s|after:2000-01-01',
        ])->validate();
        $category = $this->references->resolve('category', $v);
        $brand = $this->references->resolve('brand', $v);
        $store = $this->references->resolve('store', $v);
        $ids = ['category_id' => $category->id, 'brand_id' => $brand->id, 'store_id' => $store->id];

        $variant = json_decode($v['variant']);
        $specs = json_decode($v['specifications'] ?? '{}');
        abort_unless(is_object($variant) && is_string($variant->sku ?? null) && trim($variant->sku) !== ''
            && mb_strlen($variant->sku) <= 120, 422, 'Variant JSON needs a non-empty sku.');
        abort_unless(is_object($specs), 422, 'Specifications must be a JSON object.');
        foreach ($specs as $value) {
            abort_unless(is_scalar($value) || is_null($value), 422, 'Use flat specification values.');
        }
        if (! empty($v['gtin'])) {
            $specs->GTIN = $v['gtin'];
        }
        [$taka, $fraction] = array_pad(explode('.', (string) $v['price'], 2), 2, '');
        $minor = (int) $taka * 100 + (int) substr($fraction.'00', 0, 2);
        abort_unless($minor > 0 && $minor <= 100000000000, 422, 'Price outside supported BDT range.');
        $host = OfferDestination::host($v['url']);
        $held = $host !== strtolower($store->host);
        if (! empty($v['image_url'])) {
            OfferDestination::host($v['image_url']);
        }
        $warnings = [];
        if ($held) {
            $warnings[] = "Link from $host differs from $store->host. New offer disabled for review.";
        }
        if (! $store->active) {
            $warnings[] = 'Store is inactive.';
        }
        if (empty($v['image_url'])) {
            $warnings[] = 'No image. Using the site icon.';
        }
        if ($v['availability'] === 'unknown') {
            $warnings[] = 'Unknown availability treated as unavailable.';
        }

        // Source row numbers are not CostBD IDs. Share a model across stores and
        // keep its source SKU distinct even if slugification removes punctuation.
        $model = Str::lower(Str::squish($v['model']));
        $modelKey = $brand->id.'|'.$model;
        $modelSource = substr(Str::slug($brand->name.' '.$model), 0, 88).'-csv-'.substr(hash('sha256', $modelKey), 0, 20);
        $variantSource = 'CSV-'.hash('sha256', $modelKey.'|'.Str::lower(Str::squish($variant->sku)));
        $external = 'csv-'.$v['external_id'];
        $summary = $ids + ['price_minor' => $minor, 'warnings' => $warnings];

        return DB::transaction(function () use ($preview, $v, $store, $category, $brand, $variant, $specs, $minor, $held, $modelSource, $variantSource, $external, $summary) {
            if ($this->hasKeys) {
                $productId=DB::table('csv_import_keys')->where('source_key',$modelSource)->value('product_id');
                $variantId=DB::table('csv_import_keys')->where('source_key',$variantSource)->value('variant_id');
            } else {
                // A pre-migration database stores these identities directly on the records.
                abort_unless($preview,422,'Run the csv_import_keys migration before importing.');
                $productId=DB::table('products')->where('slug',$modelSource)->value('id');
                $variantId=DB::table('variants')->where('sku',$variantSource)->value('id');
            }
            $item=$variantId ? DB::table('variants')->where('id',$variantId)->lockForUpdate()->first() : null;
            $product=DB::table('products')->where('id',$item?->product_id ?? $productId)->lockForUpdate()->first();
            abort_if($item?->merged_into_id || $product?->merged_into_id, 422, 'A merged product needs manual review.');
            abort_if($product && ($product->brand_id != $brand->id || $product->category_id != $category->id
                || $product->store_id !== null), 422, 'Existing model has a different brand, category or owner.');
            $old = DB::table('offers')->where('store_id', $store->id)->where('external_key', $external)->lockForUpdate()->first();
            abort_if($old && ($old->variant_id !== $item?->id || $old->external_key !== $external
                || $old->purchase_type !== 'external'), 422, 'External ID already belongs to another offer.');
            abort_if(! $old && $item && DB::table('offers')->where('variant_id', $item->id)->where('store_id', $store->id)->exists(),
                422, 'This store already has a different offer for this model.');
            $stock = $v['availability'] === 'in_stock';
            if ($old) {
                if ($old->url !== $v['url']) {
                    $summary['warnings'][] = 'Existing destination preserved. Review the URL manually.';
                }
                $prior = DB::table('price_observations')->where('offer_id', $old->id)->where('observed_at', $v['updated_at'])->first();
                if ($prior) {
                    abort_if($prior->price_minor != $minor || (bool) $prior->in_stock !== $stock, 422, 'Conflicting prices or stock at the same timestamp.');

                    return $summary + ['action' => 'unchanged'];
                }
            }
            if ($preview) {
                return $summary + ['action' => $old ? 'update' : 'create'];
            }
            $slug=$product?->slug ?? CsvIdentity::slug($v['name'],$v['model']);
            $sku=$item?->sku ?? CsvIdentity::sku($variant->sku,$slug);
            $productId = $product?->id ?? DB::table('products')->insertGetId([
                'name' => $v['name'], 'slug' => $slug, 'category_id' => $category->id, 'brand_id' => $brand->id,
                'brand' => $brand->name, 'description' => $v['name'].' — '.$v['model'],
                'image' => $v['image_url'] ?? '/favicon.svg', 'published' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if (!$product) DB::table('csv_import_keys')->insert(['source_key'=>$modelSource,'product_id'=>$productId]);
            $variantId = $item?->id ?? DB::table('variants')->insertGetId([
                'sku' => $sku, 'label' => $product ? (preg_match('/^CSV-[a-f0-9]{64}$/iD',$variant->sku) ? $sku : $variant->sku) : $v['model'], 'product_id' => $productId,
                'specs' => json_encode($specs, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            if (!$item) DB::table('csv_import_keys')->insert(['source_key'=>$variantSource,'variant_id'=>$variantId]);
            if (! $old) {
                DB::table('offers')->insert([
                    'variant_id' => $variantId, 'store_id' => $store->id, 'external_key' => $external,
                    'url' => $v['url'], 'enabled' => ! $held, 'in_stock' => false, 'price_minor' => 0,
                    'observed_at' => '2000-01-01 00:00:00', 'fresh_until' => '2000-01-01 00:00:00',
                ]);
            }
            $result = $this->writer->record($store, [
                'sku' => $sku, 'external_key' => $external, 'price_minor' => $minor,
                'delivery_minor' => $old?->delivery_minor, 'observed_at' => $v['updated_at'], 'in_stock' => $stock,
            ]);

            return $summary + ['action' => $old ? $result['status'] : 'created'];
        }, 3);
    }
}
