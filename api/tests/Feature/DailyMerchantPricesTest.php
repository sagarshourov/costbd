<?php

namespace Tests\Feature;

use App\Catalog\Catalog;
use App\Catalog\Prices\MerchantPages;
use App\Catalog\Prices\PriceRefresh;
use App\Catalog\Prices\ProductPrice;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class DailyMerchantPricesTest extends TestCase
{
    use RefreshDatabase;

    private MerchantPages $pages;

    private const URL = 'https://dazzle.com.bd/product/vivo-y500-official-price-in-bangladesh';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-27 20:05:00', 'UTC'));
        Sleep::fake();
        $this->createCatalog();
        DB::table('offers')->where('id', '<>', 1)->update(['url' => null]);
        DB::table('stores')->where('id', 1)->update(['host' => 'dazzle.com.bd']);
        DB::table('offers')->where('id', 1)->update(['url' => self::URL, 'price_minor' => 3600000, 'delivery_minor' => 1500]);
        $this->pages = new class extends MerchantPages
        {
            public array $calls = [];

            public string $html = '<script type="application/ld+json">{"@graph":[{"@type":"Product","offers":{"@type":"Offer","priceCurrency":"BDT","availability":"https://schema.org/InStock","price":"35149"}}]}</script>';

            public function fetch(array $rows): array
            {
                $result = [];
                foreach ($rows as $row) {
                    $this->calls[] = $row->id;
                    $result[$row->id] = ['html' => $this->html];
                }

                return $result;
            }
        };
        $this->app->instance(MerchantPages::class, $this->pages);
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_merchant_price_ignores_regular_price_and_installments(): void
    {
        $parser = new ProductPrice;
        $html = '<meta property="product:price:amount" content="39999"><meta property="product:price:currency" content="BDT">
            <meta itemprop="price" content="38500.0000"><meta itemprop="priceCurrency" content="BDT"><p>EMI 3,083</p>';
        $this->assertSame(3850000, $parser->minor($html, self::URL));
        $this->assertSame(3514900, $parser->minor($this->pages->html, self::URL));
        $this->assertSame(100099, $parser->minor('<meta property="og:price:amount" content="1,000.99"><meta property="og:price:currency" content="BDT">', self::URL));
    }

    public function test_unreliable_pages_never_replace_existing_prices(): void
    {
        $html = $this->pages->html;
        foreach ([
            '<p>EMI 3000</p>' => 'price_missing',
            str_replace('BDT', 'USD', $html) => 'currency_mismatch',
            str_replace('InStock', 'PreOrder', $html) => 'unknown_stock',
            str_replace('35149', '0', $html) => 'invalid_price',
            str_replace('35149', '1500', $html) => 'review_change',
            $html.str_replace('35149', '34000', $html) => 'ambiguous_price',
            '<link rel="canonical" href="https://dazzle.com.bd/other">'.$html => 'different_product',
        ] as $page => $status) {
            $this->pages->html = $page;
            $this->artisan('costbd:refresh-prices --offer=1 --apply')->assertSuccessful();
            $this->assertDatabaseHas('costbd_price_checks', ['offer_id' => 1, 'status' => $status]);
            $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 3600000]);
        }
    }

    public function test_preview_does_not_write_and_scheduled_runs_resume_daily(): void
    {
        $this->artisan('costbd:refresh-prices --offer=1')->expectsOutputToContain('35149.00')->assertSuccessful();
        $this->assertDatabaseCount('costbd_price_checks', 0);
        $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 3600000]);
        $before = DB::table('price_observations')->count();
        $this->artisan('costbd:refresh-prices --scheduled')->assertSuccessful();
        $this->artisan('costbd:refresh-prices --scheduled')->assertSuccessful();
        $this->assertSame([1, 1], $this->pages->calls);
        $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 3514900, 'observed_at' => '2026-12-27 20:05:00', 'delivery_minor' => 1500, 'in_stock' => 1]);
        $this->assertDatabaseCount('price_observations', $before + 1);
        $this->artisan('costbd:refresh-prices --report')->expectsOutputToContain('Unchecked external URLs: 0')->assertSuccessful();
        Carbon::setTestNow(now()->addDay());
        $this->artisan('costbd:refresh-prices --scheduled')->assertSuccessful();
        $this->assertDatabaseCount('price_observations', $before + 2);
        $this->assertDatabaseHas('costbd_price_checks', ['offer_id' => 1, 'status' => 'unchanged']);
    }

    public function test_dhaka_time_window_and_scheduler(): void
    {
        $job = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'costbd:refresh-prices'));
        $this->assertNotNull($job);
        foreach (['19:59' => false, '20:00' => true, '20:59' => true, '21:00' => false] as $time => $due) {
            Carbon::setTestNow(Carbon::parse("2026-12-27 $time:00", 'UTC'));
            $this->assertSame($due, $job->isDue($this->app));
            if (! $due) {
                $this->artisan('costbd:refresh-prices --scheduled')->assertSuccessful();
            }
        }
        $this->assertSame([], $this->pages->calls);
    }

    public function test_non_store_links_and_direct_offers_are_not_fetched(): void
    {
        DB::table('offers')->where('id', 1)->update(['purchase_type' => 'direct']);
        DB::table('offers')->where('id', 2)->update(['url' => 'https://price.bd/go/123']);
        DB::table('offers')->where('id', 3)->update(['url' => 'https://other.example/1']);
        DB::table('offers')->where('id', 4)->update(['url' => 'https://127.0.0.1/foo']);
        $this->artisan('costbd:refresh-prices --scheduled')->assertSuccessful();
        $this->assertSame([], $this->pages->calls);
        $this->assertDatabaseCount('costbd_price_checks', 3);
        $this->assertDatabaseMissing('costbd_price_checks', ['offer_id' => 1]);
    }

    public function test_failed_downloads_and_edits_during_fetch_leave_offer_alone(): void
    {
        $job = app(PriceRefresh::class);
        $row = $job->offers()->where('o.id', 1)->first();
        $job->process($row, ['error' => 'http_429'], true);
        $this->assertDatabaseHas('costbd_price_checks', ['status' => 'http_429']);
        DB::table('offers')->where('id', 1)->update(['price_minor' => 3200000]);
        $job->process($row, ['html' => $this->pages->html], true);
        $this->assertDatabaseHas('costbd_price_checks', ['status' => 'edited_during_check']);
        $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 3200000]);
    }

    public function test_startech_out_of_stock_keeps_price_and_logs_observation_then_restocks(): void
    {
        $url = 'https://www.startech.com.bd/acefast-m6-20w-10000mah-power-bank';
        DB::table('stores')->where('id', 1)->update(['host' => 'startech.com.bd']);
        DB::table('offers')->where('id', 1)->update(['url' => $url, 'price_minor' => 264600, 'in_stock' => 1]);
        $this->pages->html = '<meta property="product:availability" content="Out Of Stock">
            <link itemprop="availability" href="http://schema.org/OutOfStock">
            <meta itemprop="price" content="2646.0000"><meta itemprop="priceCurrency" content="BDT">';
        $this->artisan('costbd:refresh-prices --offer=1')->expectsOutputToContain('in_stock 1 -> 0')->assertSuccessful();
        $this->assertDatabaseHas('offers', ['id' => 1, 'in_stock' => 1]);
        $this->assertDatabaseCount('costbd_price_checks', 0);
        $this->artisan('costbd:refresh-prices --offer=1 --apply')->expectsOutputToContain('out_of_stock')->assertSuccessful();
        $this->assertDatabaseHas('offers', ['id' => 1, 'in_stock' => 0, 'price_minor' => 264600, 'enabled' => 1, 'delivery_minor' => 1500]);
        $this->assertDatabaseHas('costbd_price_checks', ['offer_id' => 1, 'status' => 'out_of_stock', 'found_minor' => null, 'old_minor' => 264600]);
        $this->assertDatabaseHas('price_observations', ['offer_id' => 1, 'in_stock' => 0, 'price_minor' => 264600, 'observed_at' => '2026-12-27 20:05:00']);
        $this->assertFalse(app(Catalog::class)->offers()->where('o.id', 1)->exists());
        Carbon::setTestNow(now()->addDay());
        $this->pages->html = str_replace(['Out Of Stock', 'OutOfStock', '2646.0000'], ['In Stock', 'InStock', '2600.0000'], $this->pages->html);
        $this->artisan('costbd:refresh-prices --scheduled')->expectsOutputToContain('restocked')->assertSuccessful();
        $this->assertDatabaseHas('offers', ['id' => 1, 'in_stock' => 1, 'price_minor' => 260000, 'enabled' => 1]);
        $this->assertDatabaseHas('price_observations', ['offer_id' => 1, 'in_stock' => 1, 'price_minor' => 260000, 'observed_at' => '2026-12-28 20:05:00']);
        $this->assertTrue(app(Catalog::class)->offers()->where('o.id', 1)->exists());
    }

    public function test_sold_out_without_price_is_valid_but_unverified_restock_is_not(): void
    {
        $in = $this->pages->html;
        $this->pages->html = '<script type="application/ld+json">{"@type":"Product","offers":{"@type":"Offer","availability":"https://schema.org/OutOfStock"}}</script>';
        $this->artisan('costbd:refresh-prices --scheduled')->assertSuccessful();
        $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 3600000, 'in_stock' => 0]);
        foreach ([
            str_replace('35149', '0', $in),
            str_replace('35149', '400', $in),
            $in.'<meta property="product:availability" content="out of stock">',
            str_replace('InStock', 'BackOrder', $in),
            str_replace('https://schema.org/InStock', '', $in),
        ] as $page) {
            Carbon::setTestNow(now()->addMinute());
            $this->pages->html = $page;
            $this->artisan('costbd:refresh-prices --offer=1 --apply')->assertSuccessful();
            $this->assertDatabaseHas('offers', ['id' => 1, 'in_stock' => 0]);
        }
    }

    public function test_ambiguous_stock_or_changed_url_cannot_hide_an_offer(): void
    {
        $job = app(PriceRefresh::class);
        $row = $job->offers()->first();
        $sold = '<meta property="product:availability" content="out of stock">';
        $result = $job->process($row, ['html' => $this->pages->html.$sold], true);
        $this->assertSame('conflicting_stock', $result['status']);
        $this->assertDatabaseHas('offers', ['id' => 1, 'in_stock' => 1]);
        DB::table('offers')->where('id', 1)->update(['url' => self::URL.'-new']);
        $result = $job->process($row, ['html' => $sold], true);
        $this->assertSame('edited_during_check', $result['status']);
        $this->assertDatabaseHas('offers', ['id' => 1, 'in_stock' => 1]);
    }

    public function test_fusion_tech_reads_upcoming_price_without_listing_item_as_in_stock(): void
    {
        $url = 'https://www.fusiontech.com.bd/asus-rt-be58u-be3600-dual-band-wifi-7-gaming-router';
        DB::table('stores')->where('id', 1)->update(['host' => 'fusiontech.com.bd']);
        DB::table('offers')->where('id', 1)->update(['url' => $url, 'price_minor' => 1830000, 'in_stock' => 1]);
        $this->pages->html = <<<HTML
            <meta property="product:availability" content="Up Coming">
            <meta property="product:price:amount" content="18300.00">
            <meta property="product:price:currency" content="BDT">
            <p>EMI 3,264 / month</p><del>16,950</del>
            <script type="application/ld+json">{"@type":"Product","offers":{"@type":"Offer","url":"{$url}",
            "availability":"https://schema.org/OutOfStock","priceCurrency":"BDT","price":"18300.00"}}</script>
        HTML;
        $this->artisan('costbd:refresh-prices --offer=1')->expectsOutputToContain('upcoming | BDT 18300.00 -> 18300.00')->assertSuccessful();
        $this->assertDatabaseCount('costbd_price_checks', 0);
        $this->assertDatabaseHas('offers', ['id' => 1, 'in_stock' => 1]);
        $this->artisan('costbd:refresh-prices --offer=1 --apply')->assertSuccessful();
        $this->assertDatabaseHas('costbd_price_checks', ['offer_id' => 1, 'status' => 'upcoming', 'old_minor' => 1830000, 'found_minor' => 1830000]);
        $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 1830000, 'in_stock' => 0, 'enabled' => 1]);
        $this->assertDatabaseHas('price_observations', ['offer_id' => 1, 'in_stock' => 0, 'price_minor' => 1830000]);

        Carbon::setTestNow(now()->addDay());
        $this->pages->html = str_replace('18300.00', '17990.00', $this->pages->html);
        $this->artisan('costbd:refresh-prices --scheduled')->assertSuccessful();
        $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 1799000, 'in_stock' => 0]);

        Carbon::setTestNow(now()->addDay());
        $this->pages->html = str_replace(['Up Coming', 'OutOfStock'], ['In Stock', 'InStock'], $this->pages->html);
        $this->artisan('costbd:refresh-prices --scheduled')->expectsOutputToContain('restocked')->assertSuccessful();
        $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 1799000, 'in_stock' => 1]);
    }

    public function test_upcoming_preserves_price_when_missing_and_rejects_conflicting_evidence(): void
    {
        $meta = '<meta property="product:availability" content="Coming Soon">';
        $offer = str_replace('InStock', 'OutOfStock', $this->pages->html);
        $service = app(PriceRefresh::class);
        $row = $service->offers()->where('o.id', 1)->first();
        foreach ([
            $meta.$this->pages->html => 'conflicting_stock',
            $meta.str_replace('OutOfStock', 'Discontinued', $offer) => 'conflicting_stock',
            $meta.$offer.'<meta property="product:price:amount" content="29999"><meta property="product:price:currency" content="BDT">' => 'ambiguous_price',
            $meta.str_replace('BDT', 'USD', $offer) => 'currency_mismatch',
            $meta.str_replace('35149', '0', $offer) => 'invalid_price',
            $meta.str_replace('35149', '1000', $offer) => 'review_change',
        ] as $page => $reason) {
            $this->assertSame($reason, $service->process($row, ['html' => $page], true)['status']);
            $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 3600000, 'in_stock' => 1]);
        }
        $result = $service->process($row, ['html' => $meta.'<p>EMI 3,264</p>'], true);
        $this->assertSame('upcoming', $result['status']);
        $this->assertNull($result['minor']);
        $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 3600000, 'in_stock' => 0]);
    }
}
