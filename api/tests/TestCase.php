<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Tests require an isolated in-memory database.');
        }

        return $app;
    }

    /** Only used by isolated SQLite feature tests. */
    protected function createCatalog(): void
    {
        if (DB::table('products')->exists()) return;
        foreach (['Phones','Laptops'] as $category) {
            DB::table('categories')->insert(['name'=>$category, 'slug'=>strtolower($category), 'image'=>'/images/test.webp']);
        }
        $stores = ['pixel-mart','shopnest','third-shop'];
        foreach ($stores as $store) {
            DB::table('stores')->insert(['slug'=>$store,'name'=>$store,'host'=>$store.'.example','active'=>true]);
        }
        DB::table('brands')->insert(['name'=>'Apple','slug'=>'apple','active'=>true]);
        foreach (range(1,20) as $i) {
            $slug = $i === 1 ? 'apple-iphone-13-pro' : "notebook-$i";
            $product = DB::table('products')->insertGetId([
                'name'=>$i === 1 ? 'Apple iPhone 13 Pro' : "Notebook $i", 'brand'=>'Apple',
                'slug'=>$slug,'category_id'=>min(2,$i),'image'=>'/images/test.webp',
                'published'=>true,'description'=>'Testing','created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach (($i === 1 ? ['128 GB','256 GB'] : ['Black']) as $k=>$label) {
                $variant = DB::table('variants')->insertGetId([
                    'product_id'=>$product,'sku'=>strtoupper($slug).'-'.($k+1),'label'=>$label,'specs'=>'{}',
                ]);
                foreach ($stores as $j=>$store) {
                    $key = "$slug-$k";
                    DB::table('offers')->insert([
                        'variant_id'=>$variant, 'store_id'=>$j+1, 'external_key'=>$key,
                        'url'=>"https://$store.example/$key", 'enabled'=>true, 'in_stock'=>true,
                        'price_minor'=>6999000+10000*$j+100000*$k,'delivery_minor'=>0,
                        'reference_minor'=>7999000,'deal_ends_at'=>now()->addDay(),
                        'observed_at'=>now()->subMinutes(5),'fresh_until'=>now()->addDay(),
                    ]);
                }
            }
        }
        foreach ([2,4,6] as $days) {
            DB::table('price_observations')->insert(['offer_id'=>1,'price_minor'=>7019000,
                'in_stock'=>true,'delivery_minor'=>0,'observed_at'=>now()->subDays($days)]);
        }
    }
}
