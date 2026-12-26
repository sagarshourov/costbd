<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\BrandDirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BrandDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_import_is_optional_and_preserves_brand_customizations(): void
    {
        $this->getJson('/api/v1/brands')->assertOk()->assertExactJson([]);
        DB::table('brands')->insert(['name'=>'Samsung','slug'=>'my-samsung','active'=>false,'logo'=>'https://example.org/mark.png']);
        $this->seed(BrandDirectorySeeder::class);
        $this->seed(BrandDirectorySeeder::class);
        $this->assertDatabaseCount('brands',180);
        $this->assertDatabaseCount('products',0);
        $this->assertSame(180,DB::table('brands')->whereNotNull('logo')->count());
        $this->assertDatabaseHas('brands',['slug'=>'my-samsung','active'=>false,'logo'=>'https://example.org/mark.png']);
        $this->getJson('/api/v1/brands')->assertOk()->assertJsonCount(179);
        $this->getJson('/api/v1/brands/my-samsung')->assertNotFound();
        $this->getJson('/api/v1/brands/apple')->assertOk()->assertJsonPath('logo','/brand-logos/apple.webp');
    }

    public function test_only_available_models_count_and_each_product_counts_once(): void
    {
        $this->createCatalog();
        DB::table('brands')->insert(['name'=>'Empty','slug'=>'empty','active'=>true]);
        DB::table('products')->where('id',2)->update(['published'=>false]);
        DB::table('products')->where('id',3)->update(['publish_at'=>now()->addDay()]);
        DB::table('offers')->whereIn('variant_id', DB::table('variants')->where('product_id',4)->select('id'))->update(['in_stock'=>false]);
        $this->getJson('/api/v1/brands')->assertOk()->assertJsonPath('0.name','Apple')
            ->assertJsonPath('0.product_count',17)->assertJsonPath('1.product_count',0);
        $this->getJson('/api/v1/products?brand=Apple')->assertJsonPath('total',18);
    }

    public function test_admin_can_edit_a_brand_without_breaking_product_links(): void
    {
        $this->createCatalog();
        $body=['id'=>1,'name'=>'Renamed','active'=>true,'logo'=>'https://example.org/mark.png'];
        $this->actingAs(User::factory()->create(['role'=>'customer']))->postJson('/panel-api/brand',$body)->assertForbidden();
        $this->actingAs(User::factory()->create(['role'=>'admin','otp_secret'=>encrypt('key')]));
        $this->postJson('/panel-api/brand',$body)->assertOk();
        $this->getJson('/api/v1/brands/apple')->assertJsonPath('name','Renamed')->assertJsonPath('logo',$body['logo']);
        $this->assertSame(20,DB::table('products')->where('brand','Renamed')->count());
        $this->postJson('/panel-api/brand',['name'=>'Renamed','active'=>true])->assertUnprocessable();
        $this->postJson('/panel-api/brand',['logo'=>'http://example.org/logo.png']+$body)->assertUnprocessable();
    }
}
