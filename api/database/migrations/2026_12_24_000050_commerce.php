<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::table('offers', function(Blueprint $t){$t->string('purchase_type',16)->default('external');$t->unsignedInteger('quantity')->default(0);});
 Schema::create('orders', function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained();$t->foreignId('store_id')->constrained();$t->foreignId('offer_id')->constrained();$t->string('product_name');$t->unsignedInteger('quantity');$t->unsignedBigInteger('price_minor');$t->unsignedBigInteger('delivery_minor');$t->unsignedBigInteger('total_minor');$t->unsignedBigInteger('commission_minor')->default(0);$t->string('purchase_type');$t->string('recipient');$t->string('phone');$t->text('address');$t->string('status')->default('pending');$t->string('payment_status')->default('unpaid');$t->uuid('request_key');$t->unique(['user_id','request_key','offer_id']);$t->timestamps();});
 }
 public function down(): void {Schema::dropIfExists('orders');Schema::table('offers',fn(Blueprint $t)=>$t->dropColumn(['purchase_type','quantity']));}
};
