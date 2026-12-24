<?php
namespace Tests\Feature;
use App\Models\User;
use App\Catalog\Catalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class HomepageTest extends TestCase {
 use RefreshDatabase;
 public function test_admin_can_curate_homepage(): void {
  $this->seed();
  $this->getJson('/panel-api/homepage')->assertUnauthorized();
  $vendor=User::factory()->create(['role'=>'vendor','demo'=>true]);
  $this->actingAs($vendor)->withSession(['panel_version'=>$vendor->session_version]);
  $this->getJson('/panel-api/homepage')->assertForbidden();
  $admin=User::factory()->create(['role'=>'admin','demo'=>true]);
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
}
