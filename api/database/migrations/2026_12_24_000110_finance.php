<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\Services\VendorFinance;
return new class extends Migration {
 public function up(): void {
 Schema::create('commission_settings',function(Blueprint $t){$t->unsignedTinyInteger('id')->primary();$t->unsignedInteger('basis_points');$t->timestamps();});
 Schema::create('vendor_ledger',function(Blueprint $t){$t->id();$t->foreignId('store_id')->constrained();$t->foreignId('order_id')->constrained();$t->string('kind',32);$t->bigInteger('amount_minor');$t->timestamp('created_at');$t->unique(['order_id','kind']);$t->index(['store_id','id']);});
 DB::table('orders')->where('purchase_type','vendor')->where('status','delivered')->whereIn('payment_status',['verified','collected'])->orderBy('id')->chunkById(200,function($orders){foreach($orders as $o){VendorFinance::sale($o);$r=DB::table('order_returns')->where('order_id',$o->id)->where('status','refunded')->first();if($r)VendorFinance::refund($o,(int)$r->refund_minor);}});
 }
 public function down(): void {Schema::dropIfExists('vendor_ledger');Schema::dropIfExists('commission_settings');}
};
