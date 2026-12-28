<?php

namespace Tests\Feature;

use App\Catalog\Prices\MerchantPages;
use App\Catalog\Prices\PriceRefresh;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class MerchantPauseTest extends TestCase
{
    use RefreshDatabase;

    private MerchantPages $merchant;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-27 20:01:00', 'UTC'));
        Sleep::fake();
        $this->createCatalog();
        DB::table('offers')->whereNotIn('id', [1, 2, 4])->update(['url' => null]);
        $this->merchant = new class extends MerchantPages
        {
            public array $calls = [];

            public array $errors = [];

            public function fetch(array $rows): array
            {
                $result = [];
                foreach ($rows as $row) {
                    $this->calls[] = $row->id;
                    $result[$row->id] = $this->errors[$row->id] ?? ['html' => '<meta property="product:availability" content="In Stock"><meta property="product:price:amount" content="69990"><meta property="product:price:currency" content="BDT">'];
                }

                return $result;
            }
        };
        $this->app->instance(MerchantPages::class, $this->merchant);
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_respects_retry_after_skips_without_writing_and_resumes(): void
    {
        $this->merchant->errors[1] = ['error' => 'http_429', 'retry_after' => '900'];
        $this->artisan('costbd:refresh-prices --scheduled')
            ->expectsOutputToContain('pixel-mart.example | http_429 on #1 | Next eligible 2026-12-28 02:16:00 Dhaka')
            ->assertSuccessful();
        $this->assertSame([1, 2], $this->merchant->calls);
        $this->assertDatabaseHas('costbd_price_checks', ['offer_id' => 1, 'status' => 'http_429']);
        $this->assertDatabaseHas('costbd_price_checks', ['offer_id' => 2, 'status' => 'changed']);
        $this->assertDatabaseMissing('costbd_price_checks', ['offer_id' => 4]);
        $this->assertDatabaseHas('offers', ['id' => 4, 'price_minor' => 7099000, 'in_stock' => 1]);
        $this->artisan('costbd:refresh-prices --report')->expectsOutputToContain('http_429 on #1')->assertSuccessful();
        $this->merchant->errors = [];
        Carbon::setTestNow(now()->addMinutes(14));
        $this->artisan('costbd:refresh-prices --scheduled')->expectsOutputToContain('Checked 0 offers.')->assertSuccessful();
        $this->assertSame([1, 2], $this->merchant->calls);
        $this->assertSame(2, app(PriceRefresh::class)->pending('2026-12-27 20:00:00')->count());
        Carbon::setTestNow(now()->addMinutes(1));
        $this->artisan('costbd:refresh-prices --scheduled')->assertSuccessful();
        $this->assertSame([1, 2, 4, 1], $this->merchant->calls);
        $this->assertSame(0, app(PriceRefresh::class)->pending('2026-12-27 20:00:00')->count());
        $this->assertDatabaseHas('costbd_price_checks', ['offer_id' => 1, 'status' => 'unchanged']);
        $this->assertDatabaseHas('costbd_price_checks', ['offer_id' => 4, 'status' => 'changed']);
    }

    public function test_existing_pauses_and_legacy_rows(): void
    {
        Cache::put('costbd:merchant-pause:pixel-mart.example', true, 60);
        DB::table('costbd_price_checks')->insert(['offer_id' => 4, 'status' => 'host_paused', 'old_minor' => 7099000, 'checked_at' => now()]);
        $this->artisan('costbd:refresh-prices --offer=4 --apply')->expectsOutputToContain('Previous one-hour pause active')->assertSuccessful();
        $this->assertSame([], $this->merchant->calls);
        $this->artisan('costbd:refresh-prices --scheduled')->assertSuccessful();
        $this->assertSame([2], $this->merchant->calls);
        Carbon::setTestNow(now()->addSeconds(70));
        $this->artisan('costbd:refresh-prices --scheduled')->assertSuccessful();
        $this->assertSame([2, 1, 4], $this->merchant->calls);
        $this->assertDatabaseMissing('costbd_price_checks', ['status' => 'host_paused']);
    }

    public function test_403_and_explicit_http_date_apply_to_manual_checks_too(): void
    {
        $this->merchant->errors = [1 => ['error' => 'http_403'], 2 => ['error' => 'http_503', 'retry_after' => 'Sun, 27 Dec 2026 20:40:00 GMT']];
        $this->artisan('costbd:refresh-prices --scheduled')->assertSuccessful();
        $this->artisan('costbd:refresh-prices --report')
            ->expectsOutputToContain('http_403 on #1 | Next eligible 2026-12-28 03:01:00')
            ->expectsOutputToContain('http_503 on #2 | Next eligible 2026-12-28 02:40:00')->assertSuccessful();
        $this->artisan('costbd:refresh-prices --offer=1 --apply')->expectsOutputToContain('Checked 0 offers.')->assertSuccessful();
        $this->assertSame([1, 2], $this->merchant->calls);
    }

    public function test_repeated_failures_back_off_and_do_not_change_stock(): void
    {
        $this->merchant->errors = [1 => ['error' => 'http_503']];
        $this->artisan('costbd:refresh-prices --offer=1 --apply')->expectsOutputToContain('02:06:00 Dhaka')->assertSuccessful();
        Carbon::setTestNow(now()->addMinutes(5));
        $this->artisan('costbd:refresh-prices --offer=1 --apply')->expectsOutputToContain('02:16:00 Dhaka')->assertSuccessful();
        Carbon::setTestNow(now()->addMinutes(10));
        $this->artisan('costbd:refresh-prices --offer=1 --apply')->expectsOutputToContain('03:16:00 Dhaka')->assertSuccessful();
        $this->assertDatabaseHas('offers', ['id' => 1, 'price_minor' => 6999000, 'in_stock' => 1]);
    }
}
