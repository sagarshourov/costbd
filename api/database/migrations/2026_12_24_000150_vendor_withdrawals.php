<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {Schema::create('vendor_withdrawals',function(Blueprint $t){$t->id();$t->foreignId('store_id')->constrained();$t->foreignId('user_id')->constrained();$t->unsignedBigInteger('amount_minor');$t->string('request_key',64);$t->string('status',24)->default('requested');$t->timestamps();$t->unique(['store_id','request_key']);$t->index(['store_id','status']);});}
 public function down(): void {Schema::dropIfExists('vendor_withdrawals');}
};
