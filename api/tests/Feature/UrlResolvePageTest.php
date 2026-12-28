<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UrlResolvePageTest extends TestCase
{
    use RefreshDatabase;

    private const LINK = 'https://price.bd/go/4460';

    private const TARGET = 'https://pixel-mart.example/products/vivo?size=6&color=white';

    private const APPLY = ['mode' => 'apply', 'confirm' => true, 'after' => 0];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createCatalog();
        DB::table('offers')->where('id', 1)->update(['url' => self::LINK]);
        Http::preventStrayRequests();
        Http::fake([self::LINK => Http::response('', 302, ['Location' => self::TARGET])]);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['role' => 'admin', 'otp_secret' => encrypt('TEST'), 'session_version' => 3]);
        $this->actingAs($user)->withSession(['panel_version' => 3]);

        return $user;
    }

    public function test_anonymous_users_only_get_the_sign_in_page(): void
    {
        $this->get('/url_resolve')->assertOk()->assertSee('Admin sign-in')->assertDontSee('Update URLs');
        $this->postJson('/url_resolve', self::APPLY)->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_vendor_and_unenrolled_admin_are_blocked(): void
    {
        foreach (['vendor', 'admin', 'customer'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'otp_secret' => null]))->withSession(['panel_version' => 0]);
            $this->get('/url_resolve')->assertForbidden();
            $this->postJson('/url_resolve', self::APPLY)->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_session_revocation_and_disabled_user_are_enforced(): void
    {
        $this->admin();
        $this->withSession(['panel_version' => 2])->postJson('/url_resolve', self::APPLY)->assertUnauthorized();
        $this->admin();
        auth()->user()->active = false;
        $this->postJson('/url_resolve', self::APPLY)->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_only_explicit_post_changes_url_and_logs_an_event(): void
    {
        $user = $this->admin();
        $this->get('/url_resolve?mode=apply&confirm=1')->assertOk()->assertSee('Update URLs')->assertHeader('X-Frame-Options', 'DENY');
        $this->postJson('/url_resolve', ['mode' => 'apply', 'after' => 0])->assertUnprocessable();
        $this->postJson('/url_resolve', ['mode' => 'apply', 'after' => 0, 'confirm' => false])->assertUnprocessable();
        $this->postJson('/url_resolve', ['mode' => 'preview', 'after' => -1])->assertUnprocessable();
        Http::assertNothingSent();
        $this->postJson('/url_resolve', ['mode' => 'preview', 'after' => 0])->assertOk()->assertJson(['status' => 'preview', 'id' => 1]);
        $this->assertDatabaseHas('offers', ['id' => 1, 'url' => self::LINK]);
        $this->postJson('/url_resolve', self::APPLY)->assertOk()->assertJson(['status' => 'updated', 'id' => 1]);
        $this->assertDatabaseHas('offers', ['id' => 1, 'url' => self::TARGET]);
        $this->assertDatabaseHas('panel_events', ['user_id' => $user->id, 'action' => 'admin.url-resolve', 'record_id' => 1]);
        $this->postJson('/url_resolve', self::APPLY)->assertOk()->assertJson(['status' => 'done']);
        Http::assertSentCount(2);
    }

    public function test_after_id_skips_previous_candidates_and_unrelated_hosts(): void
    {
        $this->admin();
        DB::table('offers')->where('id', 2)->update(['url' => self::LINK]);
        $this->postJson('/url_resolve', ['mode' => 'apply', 'after' => 1, 'confirm' => true])->assertOk()->assertJson(['status' => 'skipped', 'id' => 2]);
        $this->assertDatabaseHas('offers', ['id' => 1, 'url' => self::LINK]);
        $this->assertDatabaseHas('offers', ['id' => 2, 'url' => self::LINK]);
        Http::assertSentCount(1);
    }
}
