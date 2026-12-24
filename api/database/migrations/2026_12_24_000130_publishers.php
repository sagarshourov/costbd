<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::create('affiliate_publishers',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained();$t->boolean('demo');$t->string('state',20)->default('pending');$t->timestamps();$t->unique(['user_id','demo']);});
 Schema::create('publisher_links',function(Blueprint $t){$t->id();$t->foreignId('publisher_id')->constrained('affiliate_publishers');$t->foreignId('offer_id')->constrained();$t->uuid('code')->unique();$t->timestamps();$t->unique(['publisher_id','offer_id']);});
 Schema::table('outbound_clicks',function(Blueprint $t){$t->foreignId('publisher_link_id')->nullable()->constrained('publisher_links');});
 }
 public function down(): void {Schema::table('outbound_clicks',function(Blueprint $t){$t->dropConstrainedForeignId('publisher_link_id');});Schema::dropIfExists('publisher_links');Schema::dropIfExists('affiliate_publishers');}
};
