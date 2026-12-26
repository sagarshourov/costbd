<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::create('payment_settings',function(Blueprint $t){$t->unsignedTinyInteger('id')->primary();$t->boolean('cod')->default(true);$t->boolean('bkash')->default(false);$t->boolean('nagad')->default(false);$t->string('bkash_number')->nullable();$t->string('nagad_number')->nullable();});
 Schema::table('orders',function(Blueprint $t){$t->string('payment_method')->default('cod');});
 Schema::create('manual_payments',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained();$t->uuid('request_key');$t->string('method');$t->string('reference');$t->unsignedBigInteger('amount_minor');$t->string('status')->default('pending');$t->foreignId('reviewer_id')->nullable()->constrained('users');$t->timestamps();$t->unique(['method','reference']);$t->unique(['user_id','request_key']);});
 }
 public function down(): void {Schema::dropIfExists('manual_payments');Schema::table('orders',fn(Blueprint $t)=>$t->dropColumn('payment_method'));Schema::dropIfExists('payment_settings');}
};
