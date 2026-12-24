<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::table('affiliate_conversions',function(Blueprint $t){$t->foreignId('publisher_id')->nullable()->constrained('affiliate_publishers');$t->unsignedInteger('publisher_rate_bps')->default(0);$t->unsignedBigInteger('publisher_minor')->default(0);});
 Schema::table('affiliate_postings',function(Blueprint $t){$t->bigInteger('publisher_minor')->default(0);});
 }
 public function down(): void {Schema::table('affiliate_postings',fn(Blueprint $t)=>$t->dropColumn('publisher_minor'));Schema::table('affiliate_conversions',function(Blueprint $t){$t->dropConstrainedForeignId('publisher_id');$t->dropColumn(['publisher_rate_bps','publisher_minor']);});}
};
