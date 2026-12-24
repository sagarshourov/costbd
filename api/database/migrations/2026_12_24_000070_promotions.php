<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('offers',fn(Blueprint $t)=>$t->string('deal_evidence',500)->nullable());
  Schema::table('watchlist',function(Blueprint $t){$t->boolean('alert_paused')->default(false);$t->boolean('alert_reached')->default(false);});
  Schema::create('coupons',function(Blueprint $t){$t->id();$t->foreignId('store_id')->constrained();$t->string('code',80);$t->string('terms',500);$t->dateTime('starts_at');$t->dateTime('ends_at');$t->boolean('active')->default(true);$t->unique(['store_id','code']);$t->timestamps();});
  Schema::create('price_notifications',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained();$t->foreignId('variant_id')->constrained();$t->unsignedBigInteger('total_minor');$t->boolean('is_read')->default(false);$t->timestamps();});
 }
 public function down(): void {Schema::dropIfExists('price_notifications');Schema::dropIfExists('coupons');Schema::table('watchlist',fn(Blueprint $t)=>$t->dropColumn(['alert_paused','alert_reached']));Schema::table('offers',fn(Blueprint $t)=>$t->dropColumn('deal_evidence'));}
};
