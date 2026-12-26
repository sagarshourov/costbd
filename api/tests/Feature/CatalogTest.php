<?php

namespace Tests\Feature;

use App\Catalog\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createCatalog();
    }

    public function test_search_is_variant_specific(): void
    {
        $this->createCatalog();
        $this->assertDatabaseCount('products', 20);
        $this->getJson('/api/v1/products?q=iphone%20256')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.sku', 'APPLE-IPHONE-13-PRO-2');
        $this->getJson('/api/v1/products/apple-iphone-13-pro?sku=invalid')->assertNotFound();
        $this->getJson('/api/v1/products?limit=99')->assertUnprocessable();
        $this->getJson('/api/v1/products?q=%25')->assertJsonPath('total', 0);
    }

    public function test_lowest_known_total_excludes_unknown_shipping_and_stale_prices(): void
    {
        DB::table('offers')->where('id', 1)->update(['delivery_minor' => null, 'price_minor' => 1]);
        DB::table('offers')->where('id', 2)->update(['fresh_until' => now()->subMinute()]);
        $this->getJson('/api/v1/products/apple-iphone-13-pro')->assertJsonCount(2, 'offers')
            ->assertJsonPath('offers.0.offer_id', 3)->assertJsonPath('offers.1.total_minor', null);
        DB::table('offers')->where('id', 3)->update(['in_stock' => false]);
        $this->getJson('/api/v1/products/apple-iphone-13-pro')->assertJsonCount(1, 'offers')->assertJsonPath('offers.0.total_minor', null);
    }

    public function test_expired_deals_and_missing_urls_are_hidden(): void
    {
        DB::table('offers')->update(['deal_ends_at' => now()->subDay()]);
        $this->getJson('/api/v1/products?deals=1')->assertJsonPath('total', 0);
        DB::table('offers')->where('id',1)->update(['url'=>null]);
        $this->getJson('/api/v1/go/1')->assertNotFound();
        $this->getJson('/api/v1/products/apple-iphone-13-pro')->assertJsonCount(2, 'offers');
    }

    public function test_collector_validates_scope_history_and_idempotency(): void
    {
        $path = '/api/v1/stores/pixel-mart/observations';
        $data = ['external_key' => 'apple-iphone-13-pro-0', 'sku' => 'APPLE-IPHONE-13-PRO-1', 'price_minor' => 4500000,
            'delivery_minor' => 0, 'currency' => 'BDT', 'in_stock' => true, 'observed_at' => now()->subSecond()->format('Y-m-d\TH:i:s\Z')];
        $this->postJson($path, $data)->assertUnauthorized();
        DB::table('stores')->where('slug', 'pixel-mart')->update(['token_hash' => hash('sha256', 'test-token')]);
        $this->withToken('test-token');
        $this->postJson('/api/v1/stores/shopnest/observations', $data)->assertUnauthorized();
        $this->postJson($path, ['price_minor' => -1] + $data)->assertUnprocessable();
        $this->postJson($path, ['sku' => 'WRONG'] + $data)->assertConflict();
        $this->postJson($path, $data)->assertOk()->assertJsonPath('status', 'updated');
        $this->postJson($path, $data)->assertJsonPath('status', 'duplicate');
        $this->postJson($path, ['price_minor' => 4400000] + $data)->assertConflict();
        $old = ['observed_at' => now()->subHours(12)->format('Y-m-d\TH:i:s\Z'), 'price_minor' => 100] + $data;
        $this->postJson($path, $old)->assertJsonPath('status', 'historical');
        $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 4500000, 'reference_minor' => 7019000]);
    }

    public function test_external_offer_needs_a_destination_before_it_can_redirect(): void
    {
        $offer = DB::table('offers')->where('id', 1);
        DB::table('offers')->where('id',1)->update(['url'=>null]);
        $this->getJson('/api/v1/go/1')->assertNotFound();
        $url = 'https://www.daraz.com.bd/catalog/?q=iphone';
        $offer->update(['url' => $url, 'affiliate' => true, 'approved_affiliate_host' => 'www.daraz.com.bd']);
        $this->getJson('/api/v1/products/apple-iphone-13-pro')->assertJsonFragment(['offer_id' => 1, 'has_destination' => 1]);
        $this->getJson('/api/v1/go/1')->assertRedirect($url);
        $this->assertDatabaseCount('outbound_clicks', 1);
    }

    public function test_live_links_accept_different_https_domains(): void
    {
        $offer = DB::table('offers')->where('id', 1);
        $offer->update(['url' => 'https://other.example/p']);
        $this->getJson('/api/v1/go/1')->assertRedirect('https://other.example/p');
        $offer->update(['url' => 'https://pixel-mart.example/p']);
        $this->getJson('/api/v1/go/1')->assertRedirect('https://pixel-mart.example/p');
        $this->assertDatabaseCount('outbound_clicks', 2);
    }

    public function test_roles_are_separate(): void
    {
        $user = new User;
        $user->role = 'customer';
        $this->assertFalse(Gate::forUser($user)->allows('manage-catalog'));
        $user->role = 'editor';
        $this->assertTrue(Gate::forUser($user)->allows('manage-catalog'));
        $this->assertFalse(Gate::forUser($user)->allows('manage-stores'));
    }

    public function test_live_registration_requires_a_valid_observation(): void
    {
        $rows = json_decode(file_get_contents(base_path('tests/mappings.json')), true);
        $registration = app(Registration::class);
        $this->assertSame(1, $registration->register($rows));
        $this->assertSame(0, $registration->register($rows));
        $this->getJson('/api/v1/products?sku=EXAMPLE-ONE-BLUE-128')->assertJsonPath('total', 0);
        DB::table('stores')->where('slug', 'example-merchant')->update(['token_hash' => hash('sha256', 'sample')]);
        $this->withToken('sample')->postJson('/api/v1/stores/example-merchant/observations', [
            'external_key' => 'one-blue-128', 'sku' => 'EXAMPLE-ONE-BLUE-128', 'price_minor' => 1234567,
            'delivery_minor' => null, 'currency' => 'BDT', 'in_stock' => true, 'observed_at' => now()->subSecond()->format('Y-m-d\TH:i:s\Z'),
        ])->assertOk()->assertJsonPath('status', 'updated');
        $this->getJson('/api/v1/products?sku=EXAMPLE-ONE-BLUE-128')->assertJsonPath('total', 1)->assertJsonPath('items.0.price_minor', 1234567);
    }

    public function test_variant_pagination_preserves_totals_and_offer_ranking(): void
    {
        foreach (['popular','low','high'] as $sort) {
            $base = '/api/v1/products?sort='.$sort;
            $all = $this->getJson($base.'&limit=48')->assertOk()->json('items');
            $second = $this->getJson($base.'&page=2&limit=12')->assertOk()
                ->assertJsonPath('total',count($all))->assertJsonPath('page',2);
            $this->assertSame(array_slice($all,12,12),$second->json('items'));
            $this->getJson($base.'&page=100')->assertJsonCount(0,'items');
        }
        $this->getJson('/api/v1/products?q=iphone&limit=1&page=2')->assertJsonPath('total',2)
            ->assertJsonPath('items.0.sku','APPLE-IPHONE-13-PRO-2');
    }

    public function test_sitemap_includes_only_published_variants(): void
    {
        $path='/api/v1/sitemap';
        $this->getJson($path)->assertJsonCount(20,'slugs')->assertJsonCount(1,'variants')
            ->assertJsonPath('variants.0.sku','APPLE-IPHONE-13-PRO-2');
        DB::table('products')->where('slug','apple-iphone-13-pro')->update(['published'=>false]);
        $this->getJson($path)->assertJsonCount(19,'slugs')->assertJsonCount(0,'variants');
        DB::table('products')->update(['published'=>false]);
        $this->getJson($path)->assertExactJson(['slugs'=>[],'variants'=>[]]);
    }

    public function test_bangla_search_accepts_category_aliases_and_local_digits(): void
    {
        $this->getJson('/api/v1/products?q='.rawurlencode('আইফোন ২৫৬'))
            ->assertOk()->assertJsonPath('total',1)->assertJsonPath('items.0.sku','APPLE-IPHONE-13-PRO-2');
        $this->getJson('/api/v1/products?q='.rawurlencode('ল্যাপটপ'))->assertOk()
            ->assertJsonPath('items.0.category','Laptops');
        DB::table('products')->where('id',1)->update(['name'=>'নীল মেঘ']);
        $this->getJson('/api/v1/products?q='.rawurlencode('নীল'))->assertJsonPath('items.0.name','নীল মেঘ');
    }

    public function test_store_redirect_only_uses_saved_offer_and_keeps_destination_out_of_body(): void
    {
        $record=DB::table('offers')->where('id',1);
        $url='https://partner.example/item?ref=costbd&item=42';
        $record->update(['url'=>$url,'affiliate'=>true,'approved_affiliate_host'=>'partner.example']);
        $this->getJson('/api/v1/products/apple-iphone-13-pro')->assertOk()->assertDontSee('partner.example');
        $this->call('HEAD','/api/v1/go/1')->assertRedirect($url);
        $this->assertDatabaseCount('outbound_clicks',0);
        $this->get('/api/v1/go/1?url=https://elsewhere.example')->assertRedirect($url)
            ->assertHeader('X-Robots-Tag','noindex, nofollow')->assertContent('');
        $this->assertDatabaseCount('outbound_clicks',1);
        $record->update(['enabled'=>false]);
        $this->get('/api/v1/go/1')->assertNotFound();
        $this->assertDatabaseCount('outbound_clicks',1);
    }
}
