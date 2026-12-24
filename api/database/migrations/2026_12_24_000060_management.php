<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
return new class extends Migration {
 public function up(): void {
  Schema::create('brands', function(Blueprint $t){$t->id();$t->string('name',70);$t->string('slug',100);$t->boolean('demo');$t->boolean('active')->default(true);$t->unique(['demo','slug']);$t->timestamps();});
  Schema::table('users',function(Blueprint $t){$t->string('phone',40)->nullable();$t->string('business_address',500)->nullable();});
  foreach(DB::table('products')->select('brand','demo')->distinct()->get() as $p) DB::table('brands')->insertOrIgnore(['name'=>$p->brand,'slug'=>Str::slug($p->brand) ?: hash('sha256',$p->brand),'demo'=>$p->demo,'created_at'=>now(),'updated_at'=>now()]);
 }
 public function down(): void {Schema::dropIfExists('brands');Schema::table('users',fn(Blueprint $t)=>$t->dropColumn(['phone','business_address']));}
};
