<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {Schema::create('order_returns',function(Blueprint $t){$t->id();$t->foreignId('order_id')->unique()->constrained();$t->text('reason');$t->string('status')->default('requested');$t->unsignedBigInteger('refund_minor')->default(0);$t->string('refund_reference')->nullable();$t->boolean('restocked')->default(false);$t->timestamps();});}
 public function down(): void {Schema::dropIfExists('order_returns');}
};
