<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('product_match_requests',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained();$t->foreignId('store_id')->constrained();$t->boolean('demo');$t->string('name',100);$t->string('brand',70);$t->string('label',120);$t->string('status',20)->default('pending');$t->foreignId('variant_id')->nullable()->constrained();$t->string('note',500)->nullable();$t->timestamps();$t->index(['demo','status']);}); }
 public function down(): void { Schema::dropIfExists('product_match_requests'); }
};
