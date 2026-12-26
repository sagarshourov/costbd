<?php

namespace Tests\Feature;

use App\Catalog\Catalog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createCatalog();
    }

    private function member(string $role): User
    {
        return User::factory()->create(['role' => $role, 'otp_secret' => $role === 'admin' ? encrypt('TEST') : null, 'store_id' => $role === 'vendor' ? 1 : null]);
    }

    private function editOffer(User $admin, array $row)
    {
        $product = (array) DB::table('products')->find(1, ['id','name','category_id','brand','description']);
        return $this->actingAs($admin)->postJson('/panel-api/product', $product + ['store_offers'=>json_encode([$row])]);
    }

    private function registration(string $role): array
    {
        return ['email' => 'test@store.example', 'role' => $role, 'name' => 'Test', 'password' => 'TestOnly12345', 'password_confirmation' => 'TestOnly12345'];
    }

    public function test_customer_profile_contact_is_persisted_and_returned_in_session(): void
    {
        $user = $this->member('customer');
        $this->actingAs($user)->withSession(['panel_version' => $user->session_version]);
        $this->postJson('/panel-api/profile', ['name'=>'Test Customer', 'phone'=>'01700000000', 'business_address'=>'Khulna'])->assertOk()->assertJsonPath('user.phone','01700000000');
        $this->getJson('/panel-api/session')->assertJsonPath('user.name','Test Customer')->assertJsonPath('user.business_address','Khulna');
        $this->assertDatabaseHas('users',['id'=>$user->id,'phone'=>'01700000000','business_address'=>'Khulna']);
        $this->postJson('/panel-api/profile',['name'=>'Test Customer','phone'=>str_repeat('1',41)])->assertUnprocessable();
        $this->postJson('/panel-api/profile',['name'=>'Test Customer','phone'=>null,'business_address'=>null])->assertOk()->assertJsonPath('user.phone',null);
    }

    public function test_private_routes_and_admin_registration_are_protected(): void
    {
        $this->getJson('/panel-api/dashboard')->assertUnauthorized();
        $this->postJson('/panel-api/register', $this->registration('admin'))->assertUnprocessable();
        $u = $this->member('customer');
        $this->actingAs($u)->postJson('/panel-api/moderate', [])->assertForbidden();
        $this->postJson('/panel-api/offer', [])->assertForbidden();
        $this->postJson('/panel-api/product', [])->assertForbidden();
        $this->getJson('/panel-api/dashboard')->assertExactJson(['items' => []]);
        $u->active = false;
        $u->save();
        $this->getJson('/panel-api/dashboard')->assertUnauthorized();
    }

    public function test_vendor_can_reach_product_validation_but_not_admin_merge(): void
    {
        $user = $this->member('vendor');
        DB::table('stores')->where('id', $user->store_id)->update(['active' => true]);
        $this->actingAs($user)->withSession(['panel_version' => $user->session_version]);
        $this->postJson('/panel-api/product', [])->assertUnprocessable();
        $this->postJson('/panel-api/auto-merge-product', [])->assertForbidden();
        $this->postJson('/panel-api/merge-product', [])->assertForbidden();
        $this->postJson('/panel-api/archive-vendor-product', [])->assertUnprocessable();
    }

    public function test_product_search_requires_admin_and_returns_matching_products(): void
    {
        $url = '/panel-api/product-search?q=iphone';
        $this->getJson($url)->assertUnauthorized();
        foreach (['customer', 'vendor'] as $role) {
            $user = $this->member($role);
            $this->actingAs($user)->withSession(['panel_version' => $user->session_version])->getJson($url)->assertForbidden();
        }
        $admin = $this->member('admin');
        $this->actingAs($admin)->withSession(['panel_version' => $admin->session_version]);
        $this->getJson($url)->assertOk()->assertJsonFragment(['slug' => 'apple-iphone-13-pro']);
        $this->getJson('/panel-api/product-search?q=x')->assertUnprocessable();
        $this->getJson('/panel-api/product-search?q=zzzznomatch')->assertExactJson(['products' => []]);
        $this->postJson('/panel-api/merge-product', [])->assertUnprocessable();
        $this->postJson('/panel-api/review-match', [])->assertUnprocessable();
        $this->postJson('/panel-api/match-request', [])->assertForbidden();
    }

    public function test_watchlist_is_bound_to_the_authenticated_customer(): void
    {
        $this->postJson('/panel-api/register', $this->registration('customer'))->assertOk();
        $sku = 'APPLE-IPHONE-13-PRO-1';
        $this->postJson('/panel-api/watch', ['sku' => $sku, 'target_minor' => 7200000])->assertJsonPath('saved.0', $sku);
        $this->getJson('/panel-api/dashboard')->assertJsonPath('items.0.target_minor', 7200000)->assertJsonPath('items.0.total', 6999000);
        $this->actingAs($this->member('customer'))->getJson('/panel-api/dashboard')->assertExactJson(['items' => []]);
        $this->postJson('/panel-api/watch', ['sku' => $sku, 'remove' => true])->assertOk();
        $this->assertDatabaseCount('watchlist', 1);
    }

    public function test_vendor_can_update_only_its_own_offer_and_public_price_changes(): void
    {
        $this->actingAs($this->member('vendor'))->getJson('/panel-api/dashboard')->assertJsonCount(1, 'stores')->assertJsonMissingPath('users');
        $v = ['price_minor' => 6500000, 'delivery_minor' => 10000, 'in_stock' => true, 'variant_id' => 1, 'store_id' => 1, 'id' => 1];
        $this->postJson('/panel-api/offer', ['store_id' => 2] + $v)->assertForbidden();
        $this->postJson('/panel-api/offer', ['id' => 2] + $v)->assertNotFound();
        $this->postJson('/panel-api/offer', ['url' => 'http://another.example/test'] + $v)->assertUnprocessable();
        $this->postJson('/panel-api/offer', $v)->assertUnprocessable();
        $this->postJson('/panel-api/offer', ['url'=>'https://pixel-mart.example/apple-iphone-13-pro-0']+$v)->assertOk();
        $this->getJson('/api/v1/products/apple-iphone-13-pro')->assertJsonPath('offers.0.total_minor', 6510000);
        $this->assertDatabaseHas('price_observations', ['offer_id' => 1, 'price_minor' => 6500000]);
        // Cross-domain HTTPS links are accepted but vendor edits must go back to review.
        $this->travel(2)->seconds();
        $this->postJson('/panel-api/offer', ['url' => 'https://another.example/test'] + $v)->assertOk();
        $this->assertDatabaseHas('offers', ['id'=>1, 'enabled'=>false, 'url'=>'https://another.example/test']);
    }

    public function test_store_and_offer_each_require_separate_approval(): void
    {
        $admin = $this->member('admin');
        $this->postJson('/panel-api/register', $this->registration('vendor') + ['store' => 'Green Shop', 'host' => 'green.example'])->assertOk();
        $vendor = User::where('role', 'vendor')->firstOrFail();
        $v = ['price_minor' => 12345, 'delivery_minor' => 0, 'in_stock' => true, 'variant_id' => 1, 'store_id' => $vendor->store_id, 'url' => 'https://green.example/apple'];
        $this->postJson('/panel-api/offer', $v)->assertForbidden();
        $this->actingAs($admin)->postJson('/panel-api/moderate', ['type' => 'stores', 'id' => $vendor->store_id, 'active' => true])->assertOk();
        $id = $this->actingAs($vendor)->postJson('/panel-api/offer', $v)->assertOk()->json('id');
        $this->assertFalse(app(Catalog::class)->offers()->where('o.id', $id)->exists());
        $this->editOffer($admin, $v + ['id'=>$id,'enabled'=>true])->assertOk();
        $this->assertTrue(app(Catalog::class)->offers()->where('o.id', $id)->exists());
        $this->postJson('/panel-api/moderate', ['type' => 'users', 'id' => $admin->id, 'active' => false])->assertForbidden();
        $this->assertDatabaseHas('panel_events', ['action'=>'Saved offer','record_id'=>$id,'user_id'=>$admin->id]);
    }

    public function test_admin_can_add_a_product_and_variant_and_hide_it(): void
    {
        DB::table('brands')->insert(['name'=>'Test','slug'=>'test','active'=>true]);
        $data = ['name' => 'Test Camera', 'category_id' => 1, 'brand' => 'Test', 'description' => 'Test product', 'image' => '/images/test.webp', 'sku' => 'TEST-001', 'label' => 'Black'];
        $id = $this->actingAs($this->member('admin'))->postJson('/panel-api/product', $data)->assertOk()->json('id');
        $this->assertDatabaseHas('variants', ['product_id' => $id, 'sku' => 'TEST-001']);
        $this->postJson('/panel-api/moderate', ['id' => $id, 'type' => 'products', 'active' => false])->assertOk();
        $this->assertDatabaseHas('products', ['id' => $id, 'published' => false]);
    }

    public function test_admin_can_save_external_domains_without_manual_approval(): void
    {
        $admin = $this->member('admin');
        $vendor = $this->member('vendor');
        $link = 'https://partner.example/item?ref=costbd';
        $v = ['price_minor' => 6999000, 'delivery_minor' => 0, 'in_stock' => true, 'variant_id' => 1, 'store_id' => 1, 'id' => 1, 'url' => $link];
        $approval = ['affiliate' => true, 'approved_affiliate_host' => 'partner.example'];
        $this->editOffer($admin, $v)->assertOk();
        $this->editOffer($admin, ['affiliate' => true] + $v)->assertOk();
        $this->editOffer($admin, ['url' => 'https://www.partner.example/item'] + $v + $approval)->assertOk();
        $this->editOffer($admin, ['url' => 'http://partner.example/item'] + $v + $approval)->assertUnprocessable();
        $this->editOffer($admin, ['url' => 'https://partner.example:444/item'] + $v + $approval)->assertUnprocessable();
        $this->actingAs($vendor)->postJson('/panel-api/offer', $approval + $v)->assertForbidden();
        $this->editOffer($admin, $v + $approval)->assertOk();
        $this->assertDatabaseHas('offers', ['id' => 1, 'url' => $link, 'approved_affiliate_host' => 'partner.example', 'affiliate' => true]);
        $this->getJson('/api/v1/go/1')->assertRedirect($link);
        $this->actingAs($vendor)->postJson('/panel-api/offer', ['url' => 'https://partner.example/different'] + $v)->assertForbidden();
        $this->travel(2)->seconds();
        unset($v['url']);
        $this->postJson('/panel-api/offer', ['price_minor' => 5500000] + $v)->assertOk();
        $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 5500000, 'url' => $link, 'affiliate' => true]);
        $this->travel(2)->seconds();
        $this->editOffer($admin, ['url' => 'https://pixel-mart.example/item'] + $v)->assertOk();
        $this->assertDatabaseHas('offers', ['id' => 1, 'affiliate' => false, 'approved_affiliate_host' => null]);
    }

    public function test_live_redirect_accepts_different_https_domains(): void
    {
        $row = DB::table('offers')->where('id', 1);
        $url = 'https://partner.example/p?ref=abc';
        $row->update(['url' => $url, 'affiliate' => true, 'approved_affiliate_host' => 'partner.example']);
        $this->getJson('/api/v1/go/1')->assertRedirect($url);
        $row->update(['affiliate' => false]);
        $this->getJson('/api/v1/go/1')->assertRedirect($url);
        $row->update(['affiliate' => true, 'url' => 'https://different.example/p']);
        $this->getJson('/api/v1/go/1')->assertRedirect('https://different.example/p');
        $this->assertDatabaseCount('outbound_clicks',3);
    }

    public function test_admin_offer_queue_filters_edits_and_moderates_only_selected_prices(): void
    {
        $admin=$this->member('admin');
        DB::table('offers')->whereIn('id',[1,2])->update(['enabled'=>false]);
        $path='/panel-api/admin-records?tab=offers&status=In%20review';
        $this->actingAs($this->member('vendor'))->getJson($path)->assertForbidden();
        $this->postJson('/panel-api/moderate',['type'=>'offers'])->assertForbidden();
        $rows=collect($this->actingAs($admin)->getJson($path)->assertOk()->json('offers'))->keyBy('id');
        $this->assertSame('In review',$rows[1]['offer_status']);
        $this->getJson($path.'&q=%231')->assertOk()->assertJsonCount(1,'offers');
        $this->postJson('/panel-api/offer',array_merge($rows[1],['price_minor'=>5000000,'original_minor'=>null]))->assertOk();
        $batch=['type'=>'offers','active'=>true,'offers'=>[$rows[2],$rows[1]]];
        $this->postJson('/panel-api/moderate',$batch)->assertStatus(409);
        $this->assertDatabaseHas('offers',['id'=>2,'enabled'=>false]);
        $batch['offers'][1]['price_minor']=5000000;
        $this->postJson('/panel-api/moderate',$batch)->assertOk();
        $this->getJson($path.'&q=%231')->assertJsonCount(0,'offers');
        $this->getJson('/panel-api/admin-records?tab=offers&status=Live&q=%231')->assertJsonCount(1,'offers');
        $this->postJson('/panel-api/moderate',['type'=>'offers','active'=>false,'offers'=>[$batch['offers'][1]]])->assertOk();
        $this->assertDatabaseHas('offers',['id'=>1,'enabled'=>false]);
        $this->assertDatabaseHas('offers',['id'=>2,'enabled'=>true]);
    }
}
