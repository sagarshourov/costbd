<?php

namespace Tests\Feature;

use App\Catalog\PriceBdResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class ResolvePriceBdTest extends TestCase
{
    use RefreshDatabase;

    private const SOURCE = 'https://price.bd/go/4460';

    private const DEST = 'https://dazzle.com.bd/product/vivo-y500-official-price-in-bangladesh?sku=abc&ref=1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createCatalog();
        Sleep::fake();
        Http::preventStrayRequests();
        DB::table('stores')->where('id', 1)->update(['host' => 'www.dazzle.com.bd']);
        DB::table('offers')->where('id', 1)->update(['url' => self::SOURCE, 'enabled' => false]);
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);
        parent::tearDown();
    }

    public function test_preview_then_apply_and_repeat(): void
    {
        Http::fake([self::SOURCE => Http::response('', 302, ['Location' => self::DEST])]);
        $before = (array) DB::table('offers')->find(1);
        $this->artisan('costbd:resolve-pricebd --limit=3')->expectsOutputToContain('Would update 1')->assertSuccessful();
        $this->assertSame($before, (array) DB::table('offers')->find(1));
        $this->artisan('costbd:resolve-pricebd --offer=1 --apply')->assertSuccessful();
        $this->assertSame(array_replace($before, ['url' => self::DEST]), (array) DB::table('offers')->find(1));
        $this->artisan('costbd:resolve-pricebd --apply')->expectsOutputToContain('Checked 0')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_skip_bad_destinations_and_failures(): void
    {
        $seq = Http::fakeSequence();
        foreach (['https://dazzle.com.bd.evil.example/product', 'https://dazzle.com.bd/', 'http://dazzle.com.bd/product',
            'https://abc@dazzle.com.bd/item', 'https://127.0.0.1/item', self::SOURCE, '/bad'] as $url) {
            $seq->push('', 302, ['Location' => $url]);
        }
        $seq->push('', 404)->push('', 200, ['Location' => self::DEST]);
        for ($i = 0; $i < 9; $i++) {
            $this->assertSame('skipped', app(PriceBdResolver::class)->resolveOffer(1, true)['status']);
        }
        $this->assertDatabaseHas('offers', ['id' => 1, 'url' => self::SOURCE]);
    }

    public function test_stop_on_429_then_resume_after_last_completed_id(): void
    {
        DB::table('offers')->where('id', 4)->update(['url' => 'https://price.bd/go/123']);
        Http::fakeSequence()->push('', 302, ['Location' => self::DEST])->push('', 429)->push('', 307, ['Location' => self::DEST]);
        $this->artisan('costbd:resolve-pricebd --apply')->expectsOutputToContain('--after=1')->assertFailed();
        $this->assertDatabaseHas('offers', ['id' => 4, 'url' => 'https://price.bd/go/123']);
        $this->artisan('costbd:resolve-pricebd --apply --after=1')->assertSuccessful();
        $this->assertDatabaseHas('offers', ['id' => 4, 'url' => self::DEST]);
    }

    public function test_never_overwrite_concurrent_edit(): void
    {
        Http::fake(function () {
            DB::table('offers')->where('id', 1)->update(['url' => 'https://dazzle.com.bd/changed']);

            return Http::response('', 302, ['Location' => self::DEST]);
        });
        $this->artisan('costbd:resolve-pricebd --apply')->expectsOutputToContain('changed during lookup')->assertSuccessful();
        $this->assertDatabaseHas('offers', ['id' => 1, 'url' => 'https://dazzle.com.bd/changed']);
    }

    public function test_excludes_internal_offers_and_invalid_sources(): void
    {
        DB::table('offers')->where('id', 1)->update(['purchase_type' => 'direct']);
        DB::table('offers')->where('id', 2)->update(['url' => 'https://price.bd/go/1/../bad']);
        DB::table('offers')->where('id', 3)->update(['url' => 'https://price.bd.evil.example/go/1']);
        Http::fake();
        $this->artisan('costbd:resolve-pricebd --apply')->assertSuccessful();
        $this->artisan('costbd:resolve-pricebd --apply --limit=-1')->assertExitCode(2);
        Http::assertNothingSent();
    }
}
