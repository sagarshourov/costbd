<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('stores', function(Blueprint $t){ $t->text('page_description')->nullable(); $t->string('banner_title',150)->nullable(); $t->string('banner_text',300)->nullable(); $t->string('cover_image',255)->nullable(); $t->string('banner_image',255)->nullable(); $t->boolean('show_banner')->default(true); $t->boolean('show_benefits')->default(true); $t->boolean('show_coupons')->default(true); }); }
 public function down(): void { Schema::table('stores',fn(Blueprint $t)=>$t->dropColumn(['page_description','banner_title','banner_text','cover_image','banner_image','show_banner','show_benefits','show_coupons'])); }
};
