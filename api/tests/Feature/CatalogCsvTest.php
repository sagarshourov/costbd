<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogCsvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'otp_secret' => encrypt('TEST')]));
        foreach ([[1, 'Home', null], [2, 'Kitchen Appliances', 1], [43, 'Blender', 2], [45, 'Blender', 1]] as [$id,$name,$parent_id]) {
            DB::table('categories')->insert(compact('id', 'name', 'parent_id') + ['slug' => "item-$id", 'image' => '/favicon.svg']);
        }
        DB::table('brands')->insert(['id' => 71, 'name' => 'Walton', 'active' => true, 'slug' => 'walton']);
        foreach ([15 => 'First Shop', 21 => 'Second Shop'] as $id => $name) {
            DB::table('stores')->insert(compact('id', 'name') + ['active' => true, 'host' => "shop$id.example", 'slug' => "shop$id"]);
        }
    }

    private function row(array $extra = []): array
    {
        return $extra + ['product_id' => '901', 'offer_id' => '902', 'name' => 'Mixer', 'brand' => 'WALTON', 'model' => 'Mixer A',
            'variant' => '{"sku":"mixer a"}', 'specifications' => '{"Speed":"2"}', 'category' => 'Kitchen   Appliances> blender',
            'store' => 'first Shop', 'url' => 'https://shop15.example/mixer', 'price' => '1352.0000', 'external_id' => 'a-10',
            'currency' => 'BDT', 'availability' => 'in_stock', 'updated_at' => '2026-12-26 03:54:48'];
    }

    private function runImport(array $rows, bool $preview = false): array
    {
        return $this->postJson('/panel-api/csv-import', compact('rows', 'preview') + ['section' => 'catalog'])
            ->assertOk()->json('results');
    }

    public function test_paths_ids_drafts_and_price_history_across_stores(): void
    {
        $rows = [$this->row(), $this->row(['store' => 'Second Shop', 'url' => 'https://shop21.example/mixer', 'price' => '999.9500'])];
        $preview = $this->runImport($rows, true);
        $this->assertSame([43, 43], array_column($preview, 'category_id'));
        $this->assertSame([15, 21], array_column($preview, 'store_id'));
        $this->assertSame([71, 71], array_column($preview, 'brand_id'));
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('offers', 0);
        $this->assertSame(['created', 'created'], array_column($this->runImport($rows), 'action'));
        $this->assertSame(['unchanged', 'unchanged'], array_column($this->runImport($rows), 'action'));
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseHas('products', ['category_id' => 43, 'brand_id' => 71, 'brand' => 'Walton', 'published' => false, 'store_id' => null]);
        $this->assertDatabaseCount('variants', 1);
        $this->assertDatabaseCount('offers', 2);
        $this->assertDatabaseCount('price_observations', 2);
        $this->assertDatabaseHas('offers', ['store_id' => 21, 'price_minor' => 99995]);
        $this->assertDatabaseHas('offers', ['store_id' => 15, 'price_minor' => 135200]);
        $this->runImport([$this->row(['updated_at' => '2026-12-27 03:00:00', 'price' => '123.50'])]);
        $this->assertDatabaseHas('offers', ['store_id' => 15, 'price_minor' => 12350]);
        $this->assertDatabaseCount('price_observations', 3);
    }

    public function test_review_suggests_parents_without_silently_selecting_them(): void
    {
        $this->postJson('/panel-api/csv-match', ['category' => ['Blender', 'Kitchen Appliances > New', 'Kitchen Appliances > Blender'],
            'store' => ['first shop'], 'brand' => ['Walton']])->assertOk()
            ->assertJsonPath('category.matches.0.ambiguous', true)
            ->assertJsonPath('category.matches.1.id', null)->assertJsonPath('category.matches.1.parent', 2)
            ->assertJsonPath('category.matches.2.id', 43)->assertJsonPath('store.matches.0.id', 15);
        $rows = [];
        foreach ([['category' => 'Blender'], ['category' => 'Wrong > Blender'], ['brand' => 'Other'], ['store' => 'Missing'],
            ['currency' => 'USD'], ['price' => '9.993'], ['category_id' => 99], ['url' => 'javascript:bad'], ['variant' => '{}']] as $v) {
            $rows[] = $this->row($v);
        }
        $this->assertSame(array_fill(0, count($rows), false), array_column($this->runImport($rows), 'ok'));
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('variants', 0);
        $this->assertDatabaseCount('offers', 0);
        $result = $this->runImport([$this->row(['category' => 'Other', 'category_id' => 43, 'store' => 'Alias', 'store_id' => 21,
            'availability' => 'unknown', 'url' => 'https://tracker.example/go/7'])])[0];
        $this->assertTrue($result['ok']);
        $this->assertNotEmpty($result['warnings']);
        $this->assertDatabaseHas('offers', ['store_id' => 21, 'enabled' => false, 'affiliate' => false, 'in_stock' => false]);
    }

    public function test_vendor_cannot_match_or_import_catalog(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'vendor', 'store_id' => 15]));
        $this->postJson('/panel-api/csv-match', [])->assertForbidden();
        $this->postJson('/panel-api/csv-import', ['section' => 'catalog', 'preview' => false, 'rows' => [$this->row()]])->assertForbidden();
        $this->getJson('/panel-api/csv-download?section=catalog&template=1')->assertForbidden();
    }

    public function test_readable_names_handle_collisions_without_cross_matching(): void
    {
        $rows=[$this->row(),$this->row(['external_id'=>'b-11','model'=>'Mixer B'])];
        $this->assertSame(['created','created'],array_column($this->runImport($rows),'action'));
        $this->assertSame(['mixer','mixer-2'],DB::table('products')->orderBy('id')->pluck('slug')->all());
        $this->assertSame(['MIXER-A','MIXER-A-2'],DB::table('variants')->orderBy('id')->pluck('sku')->all());
        $this->assertSame(['unchanged','unchanged'],array_column($this->runImport($rows),'action'));
        $this->assertDatabaseCount('products',2);
        $this->assertDatabaseCount('csv_import_keys',4);
    }

    public function test_legacy_import_can_be_cleaned_and_reimported_without_losing_a_variant(): void
    {
        $rows=[$this->row(),$this->row(['external_id'=>'blue-1','variant'=>'{"sku":"Blue"}'])];
        $this->assertSame(['created','created'],array_column($this->runImport($rows),'action'));
        $oldSlug=DB::table('csv_import_keys')->whereNotNull('product_id')->value('source_key');
        $oldSkus=DB::table('csv_import_keys')->whereNotNull('variant_id')->orderBy('variant_id')->pluck('source_key','variant_id');
        DB::table('products')->update(['slug'=>$oldSlug,'published'=>true]);
        foreach ($oldSkus as $id=>$sku) DB::table('variants')->where('id',$id)->update(['sku'=>$sku]);
        DB::table('csv_import_keys')->delete();
        \App\Catalog\CsvIdentity::convertExisting();
        \App\Catalog\CsvIdentity::convertExisting();
        $this->getJson('/api/v1/products/'.$oldSlug.'?sku='.$oldSkus->last())->assertOk()
            ->assertJsonPath('product.slug','mixer')->assertJsonPath('selected.sku','BLUE')
            ->assertJsonPath('selected.is_default',false)->assertDontSee('CSV-');
        $this->assertSame(['unchanged','unchanged'],array_column($this->runImport($rows),'action'));
        $this->assertDatabaseCount('products',1);
        $this->assertDatabaseCount('variants',2);
        $this->assertDatabaseCount('offers',2);
        $this->assertDatabaseCount('price_observations',2);
    }

    public function test_validation_without_clean_url_table_is_read_only_and_blocks_writes(): void
    {
        \Illuminate\Support\Facades\Schema::drop('csv_import_keys');
        $rows=[$this->row()];
        $this->postJson('/panel-api/csv-import',['section'=>'catalog','rows'=>$rows,'preview'=>true])
            ->assertOk()->assertJsonPath('results.0.ok',true)->assertJsonPath('import_ready',false);
        $this->postJson('/panel-api/csv-import',['section'=>'catalog','rows'=>$rows,'preview'=>false])
            ->assertStatus(422)->assertSee('csv_import_keys');
        $this->assertDatabaseCount('products',0);
        $this->assertDatabaseCount('variants',0);
        $this->assertDatabaseCount('offers',0);
    }

    public function test_805_rows_validate_in_batches_without_creating_products(): void
    {
        $rows=[];
        for ($i=1;$i<=805;$i++) $rows[]=$this->row(['model'=>'Power Bank '.$i,'external_id'=>'ref-'.$i]);
        $count=0;
        foreach (array_chunk($rows,25) as $batch) {
            $results=$this->runImport($batch,true);
            $this->assertCount(count($batch),$results);
            $count+=count(array_filter($results,fn($row)=>$row['ok']));
        }
        $this->assertSame(805,$count);
        $this->assertDatabaseCount('products',0);
        $this->assertDatabaseCount('csv_import_keys',0);
    }
}
