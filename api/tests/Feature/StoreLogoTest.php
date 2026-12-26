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
        $this->createCatalog();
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
        $admin = User::factory()->create(['role'=>'admin','otp_secret'=>encrypt('TEST')]);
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
        $vendor = User::factory()->create(['role'=>'vendor','store_id'=>1]);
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
        $this->actingAs(User::factory()->create(['role'=>'customer']))
            ->post('/panel-api/profile',['name'=>'Buyer','logo_file'=>$this->logo()],['Accept'=>'application/json'])->assertUnprocessable();
    }

    public function test_brand_upload_and_removal_use_separate_paths(): void
    {
        $admin = User::factory()->create(['role'=>'admin','otp_secret'=>encrypt('TEST')]);
        $body = ['name'=>'Local Brand','active'=>'1'];
        $id = $this->actingAs($admin)->post('/panel-api/brand',$body+['logo_file'=>$this->logo()],['Accept'=>'application/json'])
            ->assertOk()->json('id');
        $body['id']=$id;
        $brand=DB::table('brands')->where('id',$id);
        $path=$brand->value('logo');
        $this->assertStringStartsWith('/uploads/brand-', $path);
        $this->assertFileExists($this->dir.'/'.basename($path));
        $this->postJson('/panel-api/brand',$body)->assertOk();
        $this->assertSame($path,$brand->value('logo'));
        $this->postJson('/panel-api/brand',$body+['remove_logo'=>1])->assertOk();
        $this->assertNull($brand->value('logo'));
        $this->assertFileDoesNotExist($this->dir.'/'.basename($path));
    }

    public function test_gallery_files_and_failed_product_cleanup_use_configured_folder(): void
    {
        $admin = User::factory()->create(['role'=>'admin','otp_secret'=>encrypt('TEST')]);
        $body = ['name'=>'Camera ZYX','brand'=>'Apple','description'=>'Test','category_id'=>1,'confirm_distinct'=>true,'label'=>'Black','sku'=>'PHOTO-123'];
        $id = $this->actingAs($admin)->post('/panel-api/product', $body + ['photos'=>[$this->logo(),$this->logo()]], ['Accept'=>'application/json'])->assertOk()->json('id');
        $row = DB::table('products')->find($id);
        $gallery = json_decode($row->gallery,true);
        $this->assertCount(2,$gallery);
        foreach ($gallery as $url) {
            $this->assertStringStartsWith('/uploads/',$url);
            $this->assertFileExists($this->dir.'/'.basename($url));
        }
        $body['brand']='Nonexistent';
        $body['sku']='PHOTO-124';
        $this->post('/panel-api/product', $body + ['photo'=>$this->logo()], ['Accept'=>'application/json'])->assertUnprocessable();
        $this->assertCount(2, File::files($this->dir));
    }
}
