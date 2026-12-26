<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\Authenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;
    private const KEY = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
    private const PASS = 'OnlyForLocalTests123';

    private function member(string $role = 'admin'): User
    {
        return User::factory()->create(['otp_secret'=>$role==='admin'?encrypt(self::KEY):null,'role'=>$role,'password'=>self::PASS]);
    }

    private function code(): string
    {
        $digest = hash_hmac('sha1',pack('J',intdiv(time(),30)), '12345678901234567890',true);
        $n = hexdec(bin2hex(substr($digest,ord($digest[19])%16,4))) & 0x7fffffff;
        return sprintf('%06d',$n%1000000);
    }

    public function test_time_vector_and_replay(): void
    {
        self::assertSame(1,Authenticator::verify(self::KEY,'287082',-1,59));
        self::assertNull(Authenticator::verify(self::KEY,'287082',1,59));
        self::assertNull(Authenticator::verify(self::KEY,'287082',-1,120));
    }

    public function test_setup_requires_password_and_proof(): void
    {
        $u=$this->member('customer');
        $this->actingAs($u)->postJson('/panel-api/security',['action'=>'start','current_password'=>'wrong'])->assertUnprocessable();
        $this->postJson('/panel-api/security',['action'=>'start','current_password'=>self::PASS])->assertJsonStructure(['key']);
        $body=['action'=>'enable','current_password'=>self::PASS];
        $this->postJson('/panel-api/security',$body)->assertUnprocessable();
        $this->withSession(['otp_setup'=>[$u->id,encrypt(self::KEY),time()+600]])
            ->postJson('/panel-api/security',$body+['code'=>$this->code()])->assertOk()->assertJsonPath('mfa',true)->assertJsonStructure(['recovery']);
        self::assertNotSame(self::KEY,$u->refresh()->otp_secret);
        $this->getJson('/panel-api/session')->assertJsonMissingPath('recovery')->assertJsonMissingPath('user.otp_secret');
        $this->withSession(['panel_version'=>0])->getJson('/panel-api/dashboard')->assertUnauthorized();
    }

    public function test_login_requires_fresh_code_and_recovery_is_consumed(): void
    {
        $u=$this->member();
        $u->recovery_hash=hash('sha256','only-once');
        $u->save();
        $credentials=['email'=>$u->email,'role'=>'admin','password'=>self::PASS];
        $this->postJson('/panel-api/login',$credentials)->assertOk()
            ->assertJsonPath('verification_required',true)->assertJsonPath('user',null)
            ->assertJsonMissingPath('saved')->assertJsonStructure(['csrf']);
        $this->assertGuest();
        $this->getJson('/panel-api/admin-summary')->assertUnauthorized();
        $this->getJson('/panel-api/session')->assertJsonPath('user',null);
        $this->postJson('/panel-api/login-verify',['code'=>'invalid'])->assertUnprocessable();
        $this->assertGuest();
        $body=['code'=>$this->code()];
        $this->postJson('/panel-api/login-verify',$body)->assertOk()->assertJsonPath('user.id',$u->id)
            ->assertSessionMissing('pending_login');
        $this->postJson('/panel-api/logout')->assertOk();
        $this->postJson('/panel-api/login',$credentials)->assertJsonPath('verification_required',true);
        $this->postJson('/panel-api/login-verify',$body)->assertUnprocessable();
        $this->postJson('/panel-api/login-verify',['code'=>'only-once'])->assertOk()->assertJsonPath('user.id',$u->id);
        self::assertNull($u->refresh()->recovery_hash);
        $this->postJson('/panel-api/security',['action'=>'disable','current_password'=>self::PASS])->assertOk()->assertJsonPath('mfa',false);
        $this->assertDatabaseHas('panel_events',['action'=>'Recovery code used']);
    }

    public function test_customer_and_vendor_only_see_a_challenge_if_enabled(): void
    {
        foreach (['customer','vendor'] as $role) {
            $u=$this->member($role);
            $credentials=['email'=>$u->email,'role'=>$role,'password'=>self::PASS];
            $this->postJson('/panel-api/login',$credentials)->assertOk()
                ->assertJsonMissingPath('verification_required')->assertJsonPath('user.id',$u->id);
            $this->postJson('/panel-api/logout')->assertOk();
            $u->otp_secret=encrypt(self::KEY);
            $u->save();
            $this->postJson('/panel-api/login',['password'=>'bad']+$credentials)
                ->assertUnprocessable()->assertJsonMissingPath('verification_required')->assertSessionMissing('pending_login');
            $this->postJson('/panel-api/login',$credentials+['code'=>$this->code()])
                ->assertOk()->assertJsonPath('verification_required',true)->assertJsonPath('user',null);
            $this->assertGuest();
            $this->postJson('/panel-api/login-verify',['code'=>$this->code()])->assertOk()->assertJsonPath('user.id',$u->id);
            $this->postJson('/panel-api/logout')->assertOk();
        }
    }

    public function test_verification_requires_a_live_password_step_and_an_unchanged_account(): void
    {
        $u=$this->member();
        $credentials=['email'=>$u->email,'role'=>'admin','password'=>self::PASS];
        $verify=fn()=>$this->postJson('/panel-api/login-verify',['code'=>$this->code()])->assertStatus(409)->assertSessionMissing('pending_login');
        $login=fn()=>$this->postJson('/panel-api/login',$credentials)->assertJsonPath('verification_required',true);
        $verify();
        $login();
        $this->postJson('/panel-api/logout')->assertOk();
        $verify();
        $login();
        $this->travel(6)->minutes();
        $verify();
        $this->travelBack();
        $login();
        $u->increment('session_version');
        $verify();
        $login();
        $u->active=false;
        $u->save();
        $verify();
        $this->assertGuest();
    }

    public function test_login_verification_attempts_are_limited_per_account(): void
    {
        $u=$this->member();
        $credentials=['email'=>$u->email,'role'=>'admin','password'=>self::PASS];
        $this->postJson('/panel-api/login',$credentials)->assertOk();
        for ($i=0;$i<5;$i++) {
            $this->postJson('/panel-api/login-verify',['code'=>'invalid'])->assertUnprocessable();
        }
        $this->postJson('/panel-api/login',$credentials)->assertOk();
        $this->postJson('/panel-api/login-verify',['code'=>$this->code()])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_panel_permissions_and_audit(): void
    {
        $this->actingAs($this->member('vendor'))->postJson('/panel-api/finance/review',[])->assertForbidden();
        $this->getJson('/panel-api/publishers')->assertForbidden();
        $admin=$this->member();
        $this->actingAs($admin)->postJson('/panel-api/finance',['basis_points'=>400])->assertOk();
        $this->assertDatabaseHas('panel_events',['action'=>'admin.finance','user_id'=>$admin->id]);
        $this->postJson('/panel-api/finance/withdraw',[])->assertForbidden();
    }

    public function test_login_rate_limit(): void
    {
        $body=['email'=>'unknown@example.org','role'=>'customer','password'=>'incorrect'];
        for($i=0;$i<8;$i++) $this->postJson('/panel-api/login',$body)->assertUnprocessable();
        $this->postJson('/panel-api/login',$body)->assertStatus(429);
    }
}
