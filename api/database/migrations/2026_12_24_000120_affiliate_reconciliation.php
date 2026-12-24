<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::create('affiliate_conversions',function(Blueprint $t){$t->id();$t->foreignId('click_id')->constrained('outbound_clicks');$t->foreignId('store_id')->constrained();$t->string('external_ref',120);$t->unsignedBigInteger('order_minor');$t->unsignedBigInteger('commission_minor');$t->string('state',20)->default('pending');$t->foreignId('reviewer_id')->nullable()->constrained('users');$t->timestamps();$t->unique(['store_id','external_ref']);});
 Schema::create('affiliate_postings',function(Blueprint $t){$t->id();$t->foreignId('conversion_id')->constrained('affiliate_conversions');$t->foreignId('actor_id')->constrained('users');$t->string('kind',20);$t->bigInteger('receivable_minor');$t->bigInteger('revenue_minor');$t->timestamp('created_at');$t->unique(['conversion_id','kind']);});
 }
 public function down(): void {Schema::dropIfExists('affiliate_postings');Schema::dropIfExists('affiliate_conversions');}
};
