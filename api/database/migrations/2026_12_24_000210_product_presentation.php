<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('products', function(Blueprint $t){$t->json('gallery')->nullable();$t->string('meta_title',70)->nullable();$t->string('meta_description',160)->nullable();$t->string('seo_tags',500)->nullable();$t->timestamp('publish_at')->nullable();});
  Schema::table('stores',fn(Blueprint $t)=>$t->string('logo',2000)->nullable());
  Schema::table('offers',fn(Blueprint $t)=>$t->unsignedBigInteger('original_minor')->nullable());
 }
 public function down(): void {
  Schema::table('products',fn(Blueprint $t)=>$t->dropColumn(['gallery','meta_title','meta_description','seo_tags','publish_at']));
  Schema::table('stores',fn(Blueprint $t)=>$t->dropColumn('logo'));
  Schema::table('offers',fn(Blueprint $t)=>$t->dropColumn('original_minor'));
 }
};
