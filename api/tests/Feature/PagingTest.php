<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_routes_are_private(): void
    {
        foreach(['admin-summary','admin-products','admin-records'] as $path) $this->getJson('/panel-api/'.$path)->assertUnauthorized();
        foreach(['vendor','customer'] as $role){
            $user=User::factory()->create(['role'=>$role,'demo'=>true]);
            $this->actingAs($user)->withSession(['panel_version'=>$user->session_version]);
            foreach(['admin-summary','admin-products','admin-records'] as $path) $this->getJson('/panel-api/'.$path)->assertForbidden();
        }
    }

    public function test_product_page_sizes_and_navigation(): void
    {
        $this->seed();
        $user=User::factory()->create(['role'=>'admin','demo'=>true]);
        $this->actingAs($user)->withSession(['panel_version'=>$user->session_version]);
        $example=(array) DB::table('products')->first();
        unset($example['id']);
        $fixtures=[];
        for($i=1;$i<=201;$i++){
            $fixtures[]=['name'=>"Example $i",'slug'=>"example-$i"]+$example;
        }
        DB::table('products')->insert($fixtures);
        $url='/panel-api/admin-products';
        $this->getJson($url)->assertOk()->assertJsonCount(25,'products')->assertJsonMissingPath('products.0.description');
        foreach([25,50,100] as $size){
            $path=$url.'?per_page='.$size.'&q=Example&page=';
            $one=$this->getJson($path.'1')->assertOk()->assertJsonCount($size,'products')->assertJsonPath('meta.total',201)->json('products');
            $two=$this->getJson($path.'2')->assertOk()->assertJsonCount($size,'products')->assertJsonPath('meta.page',2)->json('products');
            $this->assertEmpty(array_intersect(array_column($one,'id'),array_column($two,'id')));
            $this->getJson($path.'1')->assertOk()->assertJsonPath('products.0.id',$one[0]['id']);
        }
        $this->getJson($url.'?q=Example&per_page=100&page=3')->assertOk()->assertJsonCount(1,'products');
        $this->getJson($url.'?per_page=50000')->assertUnprocessable();
        $this->getJson($url.'?page=0')->assertUnprocessable();
    }

    public function test_home_and_panel_use_bounded_pages(): void
    {
        $this->seed();
        if(getenv('COSTBD_TEST_LARGE')==='1'){
            DB::disableQueryLog();
            $this->seed(\Database\Seeders\LargeCatalogSeeder::class);
        }
        $home=$this->getJson('/api/v1/home')->assertOk()->json();
        $items=array_merge($home['deals']['items'],$home['list']['items']);
        $this->assertCount(10,$items);
        $this->assertCount(10,array_unique(array_column($items,'slug')));
        $user=User::factory()->create(['role'=>'admin','demo'=>true]);
        $this->actingAs($user)->withSession(['panel_version'=>$user->session_version]);
        $this->getJson('/panel-api/dashboard')->assertOk()->assertJsonCount(6,'offers')->assertJsonCount(0,'variants')
            ->assertJsonPath('counts.products',DB::table('products')->count());
        memory_reset_peak_usage();
        $summary=$this->getJson('/panel-api/admin-summary')->assertOk()
            ->assertJsonPath('revision','compact-admin-1')->assertJsonCount(6,'offers')
            ->assertJsonCount(0,'variants')->assertJsonMissingPath('offers.0.url');
        $this->assertLessThan(65536,strlen($summary->getContent()));
        if(getenv('COSTBD_TEST_LARGE')==='1'){
            fwrite(STDERR,'Summary peak '.memory_get_peak_usage(true).' bytes, payload '.strlen($summary->getContent())." bytes\n");
        }
        $first=$this->getJson('/panel-api/admin-records?tab=products&per_page=10')->assertOk()->assertJsonCount(10,'products')->assertJsonCount(0,'offers')->json('products');
        $next=$this->getJson('/panel-api/admin-records?tab=products&per_page=10&page=2')->assertOk()->assertJsonCount(10,'products')->json('products');
        $this->assertEmpty(array_intersect(array_column($first,'id'),array_column($next,'id')));
        $this->getJson('/panel-api/admin-records?tab=products&per_page=50000')->assertUnprocessable();
        $this->getJson('/panel-api/admin-records?tab=products&q=iphone')->assertOk()->assertJsonPath('products.0.slug','apple-iphone-13-pro');
        $this->getJson('/panel-api/admin-records?tab=editor&id=1')->assertOk()->assertJsonCount(2,'variants')->assertJsonCount(6,'offers');
        foreach(['stores','brands','categories','users','vendors','events','matches','requests'] as $tab){
            $this->getJson('/panel-api/admin-records?tab='.$tab)->assertOk()->assertJsonPath('meta.size',25);
        }
        $this->getJson('/panel-api/promotions?tab=deals&page=2')->assertOk()->assertJsonCount(10,'deals');
        $this->getJson('/panel-api/promotions?tab=coupons')->assertOk()->assertJsonCount(0,'deals');
        foreach(['finance','affiliate','publishers','payments','couriers?couriers_page=1'] as $path){
            $this->getJson('/panel-api/'.$path)->assertOk()->assertJsonStructure(['pages']);
        }
        $this->getJson('/panel-api/orders?page=1')->assertOk()->assertJsonPath('total',0);
        $this->getJson('/api/v1/products?limit=10')->assertOk()->assertJsonCount(10,'items');
        if(getenv('COSTBD_TEST_LARGE')==='1'){
            fwrite(STDERR,DB::table('products')->count().' products, '.DB::table('offers')->count().' offers, peak '.memory_get_peak_usage(true)." bytes\n");
        }
    }
}
