<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FooterSettingsTest extends TestCase
{
    use RefreshDatabase;
    public function test_footer_authorization_and_validation(): void
    {
        $path='/panel-api/footer-settings';
        $this->getJson($path)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role'=>'vendor']))->postJson($path,[])->assertForbidden();
        $this->actingAs(User::factory()->create(['role'=>'admin','otp_secret'=>encrypt('TEST')]));
        $links=['facebook'=>'https://www.facebook.com/example','youtube'=>'https://youtube.com/@example',
            'instagram'=>null,'tiktok'=>'https://www.tiktok.com/@example'];
        $this->postJson($path,$links)->assertOk();
        $this->getJson($path)->assertJsonPath('links.youtube',$links['youtube']);
        $this->getJson('/api/v1/menu')->assertJsonPath('social.facebook',$links['facebook']);
        foreach(['http://facebook.com/test','https://facebook.com.example.com/x','https://instagram.com/x'] as $bad){
            $this->postJson($path,['facebook'=>$bad]+$links)->assertUnprocessable();
        }
        $this->postJson($path,['facebook'=>'']+$links)->assertOk();
        $this->getJson('/api/v1/menu')->assertJsonPath('social.facebook',null);
        $this->getJson('/api/v1/home')->assertOk();
    }
}
