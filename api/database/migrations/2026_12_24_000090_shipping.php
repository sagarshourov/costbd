<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::create('couriers',function(Blueprint $t){$t->id();$t->boolean('demo');$t->string('name');$t->boolean('active')->default(true);$t->timestamps();$t->unique(['demo','name']);});
 Schema::table('orders',function(Blueprint $t){$t->foreignId('courier_id')->nullable()->constrained();$t->string('tracking_number',120)->nullable();$t->string('courier_name')->nullable();});
 Schema::create('order_status_events',function(Blueprint $t){$t->id();$t->foreignId('order_id')->constrained();$t->foreignId('actor_id')->constrained('users');$t->string('status');$t->timestamp('created_at');});
 }
 public function down(): void {Schema::dropIfExists('order_status_events');Schema::table('orders',function(Blueprint $t){$t->dropConstrainedForeignId('courier_id');$t->dropColumn(['tracking_number','courier_name']);});Schema::dropIfExists('couriers');}
};
