<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class StoreLogoTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->dir = sys_get_temp_dir().'/logos-'.Str::uuid();
        config(['catalog.logo_directory'=>$this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function logo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('brand.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        ));
    }

    public function test_admin_upload_keep_replace_and_remove(): void
    {
        $admin = User::factory()->create(['role'=>'admin','demo'=>true]);
        $body = ['name'=>'Logo Shop','host'=>'logoshop.example','active'=>'1'];
        $id = $this->actingAs($admin)->post('/panel-api/store', $body+['logo_file'=>$this->logo()], ['Accept'=>'application/json'])
            ->assertOk()->json('id');
        $body['id'] = $id;
        $store = DB::table('stores')->where('id',$id);
        $logo = $store->value('logo');
        $this->assertStringStartsWith('/uploads/store-', $logo);
        $this->assertFileExists($this->dir.'/'.basename($logo));
        $this->postJson('/panel-api/store',$body)->assertOk();
        $this->assertSame($logo,$store->value('logo'));
        $this->postJson('/panel-api/store',$body+['logo'=>'https://example.org/logo.png'])->assertOk();
        $this->assertSame('https://example.org/logo.png',$store->value('logo'));
        $this->postJson('/panel-api/store',$body+['remove_logo'=>1])->assertOk();
        $this->assertNull($store->value('logo'));
    }

    public function test_vendor_profile_is_scoped_and_validated(): void
    {
        $vendor = User::factory()->create(['role'=>'vendor','demo'=>true,'store_id'=>1]);
        $other = DB::table('stores')->find(2);
        $body = ['name'=>'Owner','phone'=>'01700000000','business_address'=>'Khulna','store_name'=>'New shop'];
        $this->actingAs($vendor)->post('/panel-api/profile',$body+['logo_file'=>$this->logo()],['Accept'=>'application/json'])
            ->assertOk()->assertJsonPath('user.phone',$body['phone']);
        $store = DB::table('stores')->find(1);
        $this->assertSame($body['store_name'],$store->name);
        $this->assertFileExists($this->dir.'/'.basename($store->logo));
        foreach (['store_id'=>2,'active'=>1,'host'=>'other.example','logo'=>'https://example.org/logo.png'] as $key=>$value) {
            $this->postJson('/panel-api/profile',$body+[$key=>$value])->assertUnprocessable();
        }
        $this->post('/panel-api/profile',$body+['logo_file'=>UploadedFile::fake()->createWithContent('fake.png','NOT PNG')],['Accept'=>'application/json'])->assertUnprocessable();
        $this->assertEquals($other,DB::table('stores')->find(2));
        $this->postJson('/panel-api/profile',['name'=>'Owner'])->assertOk();
        $this->assertSame($store->logo,DB::table('stores')->find(1)->logo);
        $this->postJson('/panel-api/profile',$body+['remove_logo'=>1])->assertOk();
        $this->assertNull(DB::table('stores')->find(1)->logo);
        $this->actingAs(User::factory()->create(['role'=>'customer','demo'=>true]))
            ->post('/panel-api/profile',['name'=>'Buyer','logo_file'=>$this->logo()],['Accept'=>'application/json'])->assertUnprocessable();
    }
}
