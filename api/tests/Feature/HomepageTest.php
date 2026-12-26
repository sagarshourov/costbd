<?php
namespace Tests\Feature;
use App\Models\User;
use App\Catalog\Catalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class HomepageTest extends TestCase {
 use RefreshDatabase;
 public function test_admin_can_curate_homepage(): void {
  $this->createCatalog();
  $this->getJson('/panel-api/homepage')->assertUnauthorized();
  $vendor=User::factory()->create(['role'=>'vendor']);
  $this->actingAs($vendor)->withSession(['panel_version'=>$vendor->session_version]);
  $this->getJson('/panel-api/homepage')->assertForbidden();
  $admin=User::factory()->create(['role'=>'admin','otp_secret'=>encrypt('TEST')]);
  $this->actingAs($admin)->withSession(['panel_version'=>$admin->session_version]);
  $catalog=app(Catalog::class);
  $stores=$catalog->stores()->orderByDesc('s.id')->limit(2)->pluck('s.id')->all();
  $products=$catalog->offers()->distinct()->orderByDesc('p.id')->limit(2)->pluck('p.id')->all();
  $payload=['deals'=>['mode'=>'manual','limit'=>2,'ids'=>[]],'list'=>['mode'=>'manual','limit'=>2,'ids'=>$products],'stores'=>['mode'=>'manual','limit'=>2,'ids'=>$stores]];
  $this->getJson('/panel-api/homepage-search?section=stores&q=mart')->assertOk();
  $this->postJson('/panel-api/homepage',$payload)->assertOk();
  $this->getJson('/panel-api/homepage')->assertJsonPath('list.items.0.id',$products[0]);
  $this->getJson('/api/v1/home')->assertOk()->assertJsonCount(0,'deals.items')->assertJsonCount(2,'list.items')->assertJsonPath('homeStores.0.id',$stores[0]);
  $payload['stores']['ids']=[99999999];
  $this->postJson('/panel-api/homepage',$payload)->assertUnprocessable();
 }
 public function test_sections_and_subcategories(): void {
  $this->createCatalog();
  $db=\Illuminate\Support\Facades\DB::class;
  foreach(range(1,18) as $i)$db::table('categories')->insert(['parent_id'=>1,'slug'=>'sub-'.$i,'name'=>'Sub '.$i,'image'=>'/favicon.svg']);
  $db::table('coupons')->insert(['store_id'=>1,'code'=>'EXAMPLE','terms'=>'Test','starts_at'=>now()->subDay(),'ends_at'=>now()->addDay()]);
  $this->getJson('/api/v1/home')->assertOk()->assertJsonCount(16,'layout.categories')->assertJsonPath('layout.categories.2',3)
    ->assertJsonPath('layout.brands.0.name','Apple')->assertJsonPath('layout.coupons.0.code','EXAMPLE')->assertJsonCount(3,'comparisons');
  $this->actingAs(User::factory()->create(['role'=>'admin','otp_secret'=>encrypt('TEST')]));
  $payload=[];
  foreach(\App\Catalog\Homepage::DEFAULTS as $key=>$limit){
   $this->getJson('/panel-api/homepage-search?section='.$key)->assertOk()->assertJsonStructure(['items'=>[['id','name']]]);
   $payload[$key]=['mode'=>'auto','limit'=>$limit,'ids'=>[]];
  }
  $this->getJson('/panel-api/homepage-search?section=categories&q=Sub%201')->assertOk()->assertJsonPath('items.0.parent','Phones');
  $payload['categories']=['mode'=>'manual','limit'=>2,'ids'=>[8,3,1]];
  $payload['comparisons']=['mode'=>'manual','limit'=>2,'ids'=>[5,2,7]];
  $payload['hero']=['mode'=>'manual','limit'=>1,'ids'=>[3,1]];
  $payload['benefits']=['mode'=>'manual','limit'=>2,'ids'=>[4,3]];
  $payload['deals']=['mode'=>'manual','limit'=>1,'ids'=>[9]];
  $payload['list']=['mode'=>'manual','limit'=>1,'ids'=>[9]];
  $payload['coupons']=['mode'=>'manual','limit'=>1,'ids'=>[1]];
  $payload['brands']=['mode'=>'manual','limit'=>1,'ids'=>[1]];
  $this->postJson('/panel-api/homepage',$payload)->assertOk()->assertJsonPath('categories.items.0.id',8);
  $this->getJson('/api/v1/home')->assertOk()->assertJsonPath('layout.categories',[8,3])->assertJsonPath('layout.hero',[3])
    ->assertJsonPath('layout.benefits',[4,3])->assertJsonCount(2,'comparisons')->assertJsonPath('comparisons.0.slug','notebook-5')
    ->assertJsonPath('deals.items.0.slug','notebook-9')->assertJsonPath('list.items.0.slug','notebook-9');
  $db::table('categories')->where('id',8)->delete();
  $this->getJson('/api/v1/home')->assertJsonPath('layout.categories',[3,1]);
  foreach($payload as &$section)$section['limit']=0;
  unset($section);
  $this->postJson('/panel-api/homepage',$payload)->assertOk();
  $this->getJson('/api/v1/home')->assertOk()->assertJsonCount(0,'layout.categories')->assertJsonCount(0,'layout.brands')
   ->assertJsonCount(0,'comparisons')->assertJsonCount(0,'layout.hero')->assertJsonCount(0,'deals.items')->assertJsonCount(0,'list.items');
  $payload['categories']['limit']=101;
  $this->postJson('/panel-api/homepage',$payload)->assertUnprocessable();
 }
}
