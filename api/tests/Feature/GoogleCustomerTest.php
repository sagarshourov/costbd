<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleCustomerTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google'=>['id'=>'test','secret'=>'secret','redirect'=>'http://localhost:8080/customer']]);
        Http::preventStrayRequests();
    }

    private function google(bool $verified=true): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token'=>Http::response(['access_token'=>'fake']),
            'https://openidconnect.googleapis.com/v1/userinfo'=>Http::response([
                'sub'=>'10023','email'=>'buyer@example.com','email_verified'=>$verified,'name'=>'Buyer'
            ]),
        ]);
    }

    private function start(array $data=[]): array
    {
        $url=$this->postJson('/panel-api/google-start',$data)->assertOk()->json('url');
        parse_str(parse_url($url,PHP_URL_QUERY),$params);
        $this->assertSame('S256',$params['code_challenge_method']);
        return ['state'=>$params['state'],'code'=>'sample'];
    }

    public function test_signup_and_first_password(): void
    {
        $this->google();
        $this->postJson('/panel-api/google-finish',$this->start())->assertOk()
            ->assertJsonPath('user.role','customer')->assertJsonPath('google_only',true);
        $this->assertDatabaseHas('users',['google_sub'=>'10023','email'=>'buyer@example.com']);
        $this->postJson('/panel-api/profile',['name'=>'Buyer','password'=>'password-abc123','password_confirmation'=>'password-abc123'])
            ->assertOk()->assertJsonPath('google_only',false);
    }

    public function test_invalid_state(): void
    {
        $this->start();
        $this->postJson('/panel-api/google-finish',['state'=>'wrong','code'=>'fake'])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_unverified_email(): void
    {
        $this->google(false);
        $this->postJson('/panel-api/google-finish',$this->start())->assertUnprocessable();
        $this->assertGuest();
    }

    private function buyer(): User
    {
        return User::create(['name'=>'Buyer','email'=>'buyer@example.com','password'=>'password-abc123'])->refresh();
    }

    public function test_existing_email_requires_explicit_link(): void
    {
        $this->google();
        $u=$this->buyer();
        $this->postJson('/panel-api/google-finish',$this->start())->assertUnprocessable();
        $this->assertGuest();
        $this->actingAs($u)->postJson('/panel-api/google-start',[])->assertUnprocessable();
        $this->postJson('/panel-api/google-finish',$this->start(['current_password'=>'password-abc123']))->assertOk()
            ->assertJsonPath('google_linked',true);
    }

    public function test_returning_customer(): void
    {
        $this->google();
        $u=$this->buyer();
        $u->google_sub='10023';
        $u->save();
        $this->postJson('/panel-api/google-finish',$this->start())->assertOk()->assertJsonPath('user.id',$u->id);
        $this->assertDatabaseCount('users',1);
    }

    public function test_mfa_stays_pending(): void
    {
        $this->google();
        $u=$this->buyer();
        $u->google_sub='10023';
        $u->otp_secret=encrypt('test');
        $u->save();
        $this->postJson('/panel-api/google-finish',$this->start())->assertOk()
            ->assertJsonPath('verification_required',true);
        $this->assertGuest();
    }

    public function test_disabled_and_privileged_accounts_denied(): void
    {
        $this->google();
        $u=$this->buyer();
        $u->google_sub='10023';
        foreach (['admin','vendor','customer'] as $role) {
            $u->role=$role;
            $u->active=$role!=='customer';
            $u->save();
            $this->postJson('/panel-api/google-finish',$this->start())->assertForbidden();
            $this->assertGuest();
        }
    }
}
