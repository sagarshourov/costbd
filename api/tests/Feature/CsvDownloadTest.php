<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CsvDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_download_products_and_template(): void
    {
        $this->createCatalog();
        $admin = User::factory()->create(['role'=>'admin','otp_secret'=>encrypt('TEST')]);
        $this->actingAs($admin)->withSession(['panel_version'=>$admin->session_version]);
        foreach (['', '&template=1'] as $suffix) {
            $response = $this->getJson('/panel-api/csv-download?section=products'.$suffix);
            $response->assertOk()->assertHeader('Content-Type','text/csv; charset=UTF-8');
            $response->assertDownload($suffix ? 'products-template.csv' : 'products.csv');
            $this->assertStringContainsString('id,name,brand,category_id', $response->streamedContent());
        }
    }

    public function test_customer_cannot_download_catalogue_csv(): void
    {
        $customer = User::factory()->create(['role'=>'customer']);
        $this->actingAs($customer)->withSession(['panel_version'=>$customer->session_version]);
        $this->getJson('/panel-api/csv-download?section=products')->assertForbidden();
    }
}
