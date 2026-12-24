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
        return User::factory()->create(['demo'=>true,'role'=>$role,'password'=>self::PASS]);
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
        $u->otp_secret=encrypt(self::KEY);
        $u->recovery_hash=hash('sha256','only-once');
        $u->save();
        $credentials=['email'=>$u->email,'role'=>'admin','password'=>self::PASS];
        $this->postJson('/panel-api/login',$credentials)->assertUnprocessable();
        $this->assertGuest();
        $body=$credentials+['code'=>$this->code()];
        $this->postJson('/panel-api/login',$body)->assertOk();
        $this->postJson('/panel-api/logout')->assertOk();
        $this->postJson('/panel-api/login',$body)->assertUnprocessable();
        $this->postJson('/panel-api/login',$credentials+['code'=>'only-once'])->assertOk();
        self::assertNull($u->refresh()->recovery_hash);
        $this->postJson('/panel-api/security',['action'=>'disable','current_password'=>self::PASS])->assertOk()->assertJsonPath('mfa',false);
        $this->assertDatabaseHas('panel_events',['action'=>'Recovery code used']);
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
