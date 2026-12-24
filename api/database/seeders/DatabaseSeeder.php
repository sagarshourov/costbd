<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('catalog.demo') || DB::table('products')->exists()) {
            return;
        }
        DB::transaction(function () {
            $categories = [];
            $stores = [];
            foreach (['Phones' => '123-2', 'Laptops' => '78-1', 'Audio' => '101-0', 'Watches' => '106-1', 'Tablets' => '159-0', 'Appliances' => '51-0', 'Fashion' => '88-0', 'Beauty' => '10-0'] as $name => $image) {
                $categories[$name] = DB::table('categories')->insertGetId(['name' => $name, 'slug' => Str::slug($name), 'image' => "/images/$image.webp"]);
            }
            foreach (['Pixel Mart', 'ShopNest', 'Gadget Bay', 'Tech Lane', 'Nova Store'] as $name) {
                $slug = Str::slug($name);
                $stores[] = DB::table('stores')->insertGetId(['name' => $name, 'slug' => $slug, 'host' => $slug.'.example', 'active' => true, 'demo' => true]);
            }
            $rows = [
                ['Apple iPhone 13 Pro', 'Phones', '123-2', 69990, '128 GB / Sierra Blue', '6.1-inch OLED', 79990],
                ['Apple AirPods Max', 'Audio', '101-0', 49990, 'Silver / Over-ear', 'Active noise cancellation', 58990],
                ['Dell XPS 13 9300', 'Laptops', '82-1', 89990, '16 GB / 512 GB SSD', '13.4-inch display', 104990],
                ['Apple Watch Series 4', 'Watches', '106-1', 18990, '44 mm / Gold', 'GPS model', 22990],
                ['Realme C35', 'Phones', '128-2', 14500, '4 GB / 128 GB', 'Glowing Green', 16990],
                ['Apple MacBook Pro 14', 'Laptops', '78-1', 154990, '16 GB / 512 GB SSD', 'Space Grey', 182990],
                ['Apple AirPods', 'Audio', '100-0', 12490, 'White / Wireless', 'Charging case included', 15490],
                ['Apple iPad mini 6', 'Tablets', '159-0', 43990, '64 GB / Wi-Fi', 'Starlight', 49990],
                ['Samsung Galaxy S10', 'Phones', '133-2', 22990, '128 GB / Midnight Black', '6.1-inch AMOLED', 0],
                ['Apple HomePod mini', 'Audio', '103-0', 10990, 'Space Grey', 'Compact smart speaker', 0],
                ['ASUS ZenBook Pro Duo', 'Laptops', '79-0', 138990, '16 GB / 1 TB SSD', 'Dual display', 0],
                ['Samsung Galaxy Tab S8 Plus', 'Tablets', '160-0', 76990, '128 GB / Graphite', '12.4-inch display', 0],
                ['Nova Countertop Blender', 'Appliances', '51-0', 2890, '1.5 L / Silver', 'Glass pitcher', 3490],
                ['Nova Microwave Oven', 'Appliances', '66-0', 9490, '20 L / White', 'Countertop', 0],
                ['Nike Air Jordan 1', 'Fashion', '88-0', 12490, 'EU 42 / Red and Black', 'High-top trainers', 14990],
                ['Puma Future Rider', 'Fashion', '90-0', 7990, 'EU 41 / Multicolour', 'Low-top trainers', 0],
                ['Gucci Bloom', 'Beauty', '10-0', 8790, '50 ml / Eau de Parfum', 'Floral fragrance', 10290],
                ['Chanel Coco Noir', 'Beauty', '7-0', 12990, '50 ml / Eau de Parfum', 'Spray bottle', 0],
                ['Longines Master Collection', 'Watches', '94-0', 199990, '40 mm / Steel', 'Automatic movement', 0],
                ['OPPO F19 Pro Plus', 'Phones', '126-0', 24790, '8 GB / 128 GB', 'Space Silver', 0],
            ];
            $now = now()->startOfMinute();
            foreach ($rows as $i => [$name,$cat,$image,$price,$label,$feature,$was]) {
                $slug = Str::slug($name);
                DB::table('brands')->insertOrIgnore(['name'=>explode(' ', $name)[0],'slug'=>Str::slug(explode(' ', $name)[0]),'demo'=>true,'created_at'=>$now,'updated_at'=>$now]);
                $product = DB::table('products')->insertGetId([
                    'name' => $name, 'category_id' => $categories[$cat], 'slug' => $slug, 'image' => "/images/$image.webp",
                    'brand' => explode(' ', $name)[0], 'description' => "Compare store prices, delivery costs and recent price changes for the $name. $feature.",
                    'published' => true, 'demo' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $options = [$label];
                if ($i === 0) {
                    $options[] = '256 GB / Sierra Blue';
                }
                foreach ($options as $k => $option) {
                    $variant = DB::table('variants')->insertGetId(['product_id' => $product, 'sku' => strtoupper($slug).'-'.($k + 1), 'label' => $option,
                        'specs' => json_encode(['Configuration' => $option, 'Feature' => $feature, 'Condition' => 'New'])]);
                    for ($j = 0; $j < 3 + ($i % 3); $j++) {
                        $store = $stores[($i + $j) % 5];
                        $current = ($price + $k * 7000 + $j * max(120, round($price * 0.018 / 10) * 10)) * 100;
                        $ref = $was && ! $j && ! $k ? $was * 100 : null;
                        $stamp = $now->copy()->subMinutes($i + $j * 7 + 2);
                        $delivery = $j === 0 ? 0 : ($j === 4 ? null : 10000);
                        $id = DB::table('offers')->insertGetId([
                            'store_id' => $store, 'variant_id' => $variant, 'external_key' => "$slug-$k", 'enabled' => true,
                            'in_stock' => true, 'price_minor' => $current, 'reference_minor' => $ref, 'delivery_minor' => $delivery,
                            'observed_at' => $stamp, 'fresh_until' => $stamp->copy()->addDays(30),
                            'deal_ends_at' => $ref ? $now->copy()->addDays(7) : null,
                        ]);
                        $points = [];
                        foreach ([28, 21, 14, 7, 3, 1, 0] as $d) {
                            $past = $d === 0 ? $current : ($ref && $d >= 3 ? $ref : $current + ($d % 5 + 1) * 10000);
                            $points[] = ['offer_id' => $id, 'price_minor' => $past, 'delivery_minor' => $delivery, 'in_stock' => true, 'observed_at' => $stamp->copy()->subDays($d)];
                        }
                        DB::table('price_observations')->insert($points);
                    }
                }
            }
        });
    }
}
