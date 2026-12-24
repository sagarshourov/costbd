<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::table('vendor_withdrawals',function(Blueprint $t){$t->foreignId('approved_by')->nullable()->constrained('users');$t->string('payment_reference',120)->nullable()->unique();$t->timestamp('paid_at')->nullable();});
 Schema::create('vendor_withdrawal_events',function(Blueprint $t){$t->id();$t->foreignId('withdrawal_id')->constrained('vendor_withdrawals');$t->foreignId('actor_id')->constrained('users');$t->string('from_status',24);$t->string('to_status',24);$t->string('note',500);$t->timestamp('created_at');});
 }
 public function down(): void {Schema::dropIfExists('vendor_withdrawal_events');Schema::table('vendor_withdrawals',function(Blueprint $t){$t->dropConstrainedForeignId('approved_by');$t->dropUnique(['payment_reference']);$t->dropColumn(['payment_reference','paid_at']);});}
};
