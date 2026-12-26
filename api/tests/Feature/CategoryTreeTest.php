<?php

namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CategoryTreeTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void {
        $this->actingAs(User::factory()->create(['role'=>'admin','otp_secret'=>encrypt('TEST')]));
    }
    private function add(string $name, ?int $parent=null): int {
        return $this->postJson('/panel-api/category',['name'=>$name,'parent_id'=>$parent])
            ->assertOk()->json('id');
    }

    public function test_parents_include_descendants_but_siblings_stay_separate(): void {
        $this->createCatalog();
        $this->admin();
        $a=$this->add('Electronics');
        $b=$this->add('Portable',$a);
        $this->postJson('/panel-api/category',['id'=>1,'name'=>'Handsets','parent_id'=>$b])->assertOk();
        $this->assertDatabaseHas('categories',['slug'=>'phones','name'=>'Handsets','parent_id'=>$b]);
        foreach (['electronics','portable','phones'] as $slug) {
            $this->getJson('/api/v1/products?category='.$slug)->assertOk()->assertJsonPath('total',2);
        }
        $this->getJson('/api/v1/products?category=unknown')->assertJsonPath('total',0);
        $this->getJson('/api/v1/menu')->assertJsonFragment(['name'=>'Handsets','parent_id'=>$b]);
        $this->getJson('/panel-api/admin-records?tab=categories&q=Handsets')->assertOk()->assertJsonPath('categories.0.depth',3);
        $this->postJson('/panel-api/category',['name'=>'Nested','parent_id'=>1])->assertUnprocessable();
        $this->postJson('/panel-api/category',['name'=>'Loop','id'=>$a,'parent_id'=>$b])->assertUnprocessable();
        $this->postJson('/panel-api/category',['name'=>'Move','id'=>$a,'parent_id'=>2])->assertUnprocessable();
        $this->postJson('/panel-api/category',['name'=>'Missing','parent_id'=>10000])->assertUnprocessable();
        $this->postJson('/panel-api/category',['name'=>'Portable','parent_id'=>$a])->assertUnprocessable();
        $this->postJson('/panel-api/category',['name'=>'Portable','id'=>$b,'parent_id'=>null])->assertOk();
        $this->getJson('/api/v1/products?category=electronics')->assertJsonPath('total',0);
    }

    public function test_starter_tree_is_explicit_and_safe_to_repeat(): void {
        $url='/panel-api/category';
        $this->actingAs(User::factory()->create(['role'=>'vendor']))->postJson($url,['install_tree'=>true])->assertForbidden();
        $this->admin();
        $this->postJson($url,['install_tree'=>true])->assertOk();
        $count=DB::table('categories')->count();
        $this->assertGreaterThan(40,$count);
        $this->postJson($url,['install_tree'=>true])->assertUnprocessable();
        $this->artisan('catalog:categories')->assertExitCode(0);
        $this->assertDatabaseCount('categories',$count);
        $this->assertDatabaseCount('products',0);
        $this->assertDatabaseCount('stores',0);
        $this->assertDatabaseHas('categories',['name'=>'Air Fryer','parent_id'=>DB::table('categories')->where('slug','kitchen-appliances')->value('id')]);
    }

    public function test_signup_validates_and_deduplicates(): void {
        $this->postJson('/api/v1/newsletter',['email'=>'wrong'])->assertUnprocessable();
        foreach (['News@example.org','news@example.org'] as $email) {
            $this->postJson('/api/v1/newsletter',compact('email'))->assertOk();
        }
        $this->assertDatabaseCount('newsletter_subscribers',1);
    }
}
