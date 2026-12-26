<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InstallationTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_install_and_repeated_seeding_leave_catalog_and_accounts_empty(): void
    {
        $this->seed();
        $this->seed();
        foreach (['products','categories','brands','stores','offers','users','orders','watchlist','price_observations','payment_settings','commission_settings','homepage_settings'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->getJson('/api/v1/menu')->assertExactJson(['brands'=>[],'categories'=>[],'stores'=>[]]);
        $this->getJson('/api/v1/home')->assertOk()->assertJsonCount(0,'list.items')->assertJsonCount(0,'deals.items')->assertJsonCount(0,'homeStores');
        $this->getJson('/api/v1/sitemap')->assertExactJson(['slugs'=>[],'variants'=>[]]);
        $this->getJson('/panel-api/session')->assertOk()->assertJsonPath('user',null);
    }

    public function test_unmigrated_catalog_cannot_be_served(): void
    {
        DB::table('migrations')->where('migration','2026_12_26_000240_single_catalog')->delete();
        $this->getJson('/api/v1/menu')->assertStatus(503);
        $this->getJson('/panel-api/session')->assertStatus(503);
    }

    public function test_new_admin_needs_authenticator_setup(): void
    {
        $password = bin2hex(random_bytes(12));
        $this->artisan('panel:admin', ['email'=>'first@example.org'])
            ->expectsQuestion('Administrator password (12–72 bytes)', $password)
            ->expectsQuestion('Confirm password', $password)->assertExitCode(0);
        $this->postJson('/panel-api/login',['role'=>'admin','email'=>'first@example.org','password'=>$password])
            ->assertOk()->assertJsonPath('requires_mfa',true);
        $this->getJson('/panel-api/admin-summary')->assertForbidden();
        $this->postJson('/panel-api/security',['action'=>'start','current_password'=>$password])
            ->assertOk()->assertJsonStructure(['key']);
    }
}
