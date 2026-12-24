<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LargeCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (!config('catalog.demo') || app()->environment('production')) {
            throw new \RuntimeException('Large catalog is for demo environments only.');
        }
        $now = now()->startOfMinute();
        // Fictional model families; bundled photos are representative, not exact models.
        $families = [
            ['Phones','Aster','Pulse','123-2',22000,['128 GB / Black','256 GB / Blue','512 GB / Silver']],
            ['Phones','Orbit','Nova','128-2',14000,['64 GB / Green','128 GB / Black','256 GB / Blue']],
            ['Laptops','Vertex','Studio','78-1',85000,['8 GB / 256 GB SSD','16 GB / 512 GB SSD','32 GB / 1 TB SSD']],
            ['Laptops','Nexora','Book','82-1',65000,['8 GB / 256 GB SSD','16 GB / 512 GB SSD','32 GB / 1 TB SSD']],
            ['Audio','Sonora','Wave','101-0',5500,['Silver','Black','Blue']],
            ['Audio','Auralis','Buds','100-0',2800,['White','Black','Blue']],
            ['Watches','Chronova','Active','106-1',6500,['40 mm / Black','44 mm / Silver','46 mm / Gold']],
            ['Tablets','Lumina','Tab','159-0',26000,['64 GB / Wi-Fi','128 GB / Wi-Fi','256 GB / Wi-Fi']],
            ['Appliances','Homevia','Blend','51-0',3200,['1.0 L','1.5 L','2.0 L']],
            ['Fashion','Stride','Urban','88-0',3500,['EU 40','EU 42','EU 44']],
            ['Beauty','Floravia','Essence','10-0',2400,['30 ml','50 ml','100 ml']],
        ];
        $categories = [];
        foreach ($families as [$cat,$brand,$family,$image]) {
            DB::table('categories')->insertOrIgnore(['name'=>$cat,'slug'=>Str::slug($cat),'image'=>"/images/$image.webp"]);
            $categories[$cat] = DB::table('categories')->where('slug',Str::slug($cat))->value('id');
            DB::table('brands')->insertOrIgnore(['name'=>$brand,'slug'=>Str::slug($brand),'demo'=>true,'created_at'=>$now,'updated_at'=>$now]);
        }
        $stores = [];
        $cities = ['Dhaka','Khulna','Chattogram','Sylhet','Rajshahi','Barishal','Rangpur','Cumilla','Jashore','Mymensingh'];
        $prefix = ['Urban','Metro','Prime','Digital','Smart','Value','Elite','Next','Bright','Central'];
        $suffix = ['Mart','Hub','Gallery','Market','Corner','Outlet','Shop','Plaza','Point','Bazaar'];
        for ($i=0;$i<1000;$i++) {
            $name=$prefix[$i%10].' '.$suffix[intdiv($i,10)%10].' '.$cities[intdiv($i,100)];
            $slug='demo-catalog-store-'.($i+1);
            DB::table('stores')->insertOrIgnore(['name'=>$name,'slug'=>$slug,'host'=>$slug.'.example','active'=>true,'demo'=>true]);
            $stores[] = DB::table('stores')->where('slug',$slug)->where('demo',true)->value('id') ?? throw new \RuntimeException('Demo store slug collision');
        }
        for ($start=0;$start<50000;$start+=200) {
            DB::transaction(function() use ($start,$families,$categories,$stores,$now) {
                $products=[]; $variants=[]; $offers=[]; $history=[];
                for ($i=$start;$i<$start+200;$i++) {
                    [$cat,$brand,$family,$image,$base,$options]=$families[$i%count($families)];
                    $model=str_pad((string)(intdiv($i,count($families))+101),4,'0',STR_PAD_LEFT);
                    $name="$brand $family $model"; $slug='demo-catalog-'.Str::slug($name);
                    $products[]=['name'=>$name,'slug'=>$slug,'category_id'=>$categories[$cat],'brand'=>$brand,'image'=>"/images/$image.webp",'description'=>"Compare prices and configurations for $name. Fictional demonstration model; image is representative.",'meta_title'=>"$name Price in Bangladesh",'meta_description'=>"Compare demo store prices, delivery and configurations for $name.",'published'=>true,'demo'=>true,'created_at'=>$now,'updated_at'=>$now];
                }
                DB::table('products')->insertOrIgnore($products);
                $ids=DB::table('products')->where('demo',true)->whereIn('slug',array_column($products,'slug'))->pluck('id','slug');
                foreach ($products as $offset=>$p) {
                    $i=$start+$offset; [$cat,$brand,$family,$image,$base,$options]=$families[$i%count($families)];
                    for($k=0;$k<2+$i%2;$k++) {
                        $variants[]=['product_id'=>$ids[$p['slug']],'sku'=>'DEMO-CATALOG-'.($i+1).'-'.($k+1),'label'=>$options[$k],'specs'=>json_encode(['Configuration'=>$options[$k],'Condition'=>'New','Model'=>$p['name']])];
                    }
                }
                DB::table('variants')->insertOrIgnore($variants);
                $vids=DB::table('variants')->whereIn('sku',array_column($variants,'sku'))->pluck('id','sku');
                foreach($variants as $v) {
                    [, , $n,$k]=explode('-',$v['sku']); // DEMO-CATALOG-number-variant
                    $i=(int)$n-1; $k=(int)$k-1; $base=$families[$i%count($families)][4];
                    for($j=0;$j<3;$j++) {
                        $price=(int)(round(($base*(0.85+($i%31)/100)+$base*$k*.12+$base*$j*.035)/10)*1000);
                        $offers[]=['variant_id'=>$vids[$v['sku']],'store_id'=>$stores[($i*7+$k*13+$j*97)%1000],'external_key'=>$v['sku'],'enabled'=>true,'in_stock'=>($i+$j)%19!==0,'price_minor'=>$price,'reference_minor'=>$price+ (int)round($price*.08),'delivery_minor'=>$j===0?0:($j===1?8000:12000),'observed_at'=>$now,'fresh_until'=>$now->copy()->addDays(30),'purchase_type'=>'external','affiliate'=>false];
                    }
                }
                foreach(array_chunk($offers,500) as $chunk) DB::table('offers')->insertOrIgnore($chunk);
                $offerIds=DB::table('offers')->whereIn('variant_id',$vids->values()->all())->get(['id','price_minor','delivery_minor','in_stock','observed_at']);
                foreach($offerIds as $o) $history[]=['offer_id'=>$o->id,'price_minor'=>$o->price_minor,'delivery_minor'=>$o->delivery_minor,'in_stock'=>$o->in_stock,'observed_at'=>$o->observed_at];
                foreach(array_chunk($history,500) as $chunk) DB::table('price_observations')->insertOrIgnore($chunk);
            });
            if ($start%2000===0) $this->command?->info('Processed '.($start+200).' / 50000 products');
        }
        $this->command?->info('Large demo catalog complete.');
    }
}
