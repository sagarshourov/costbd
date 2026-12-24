<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ReturnController extends Controller {
 public function save(Request $r): array {
 $u=auth()->user();abort_unless($u && $u->active && (bool)$u->demo===(bool)config('catalog.demo'),401);
 $v=$r->validate(['id'=>'required|integer','action'=>'required|in:request,accept,reject,approve,complete','reason'=>'required_if:action,request|nullable|string|max:2000','refund_minor'=>'required_if:action,approve|nullable|integer|min:1','refund_reference'=>'required_if:action,complete|nullable|string|max:255','restock'=>'nullable|boolean']);
 return DB::transaction(function()use($u,$v){
 $q=DB::table('orders')->where('id',$v['id'])->whereIn('store_id',DB::table('stores')->where('demo',config('catalog.demo'))->select('id'));
 if($u->role==='customer')$q->where('user_id',$u->id);elseif($u->role==='vendor')$q->where('store_id',$u->store_id)->where('purchase_type','vendor');else abort_unless($u->role==='admin',403);
 $o=$q->lockForUpdate()->firstOrFail();$a=$v['action'];$ret=DB::table('order_returns')->where('order_id',$o->id);$x=$ret->first();
 abort_unless($o->status==='delivered' && in_array($o->payment_status,['verified','collected']),422,'Only delivered paid orders are eligible.');
 if($a==='request'){abort_unless($u->role==='customer',403);abort_if($x,422,'Return already requested.');$ret->insert(['order_id'=>$o->id,'reason'=>$v['reason'],'created_at'=>now(),'updated_at'=>now()]);}
 else {abort_unless($x,404);$data=['updated_at'=>now()];
 if(in_array($a,['accept','reject'])){abort_unless(in_array($u->role,['admin','vendor']),403);abort_unless($x->status==='requested',422);$data['status']=$a==='accept'?'accepted':'rejected';}
 elseif($a==='approve'){abort_unless($u->role==='admin',403);abort_unless($x->status==='accepted' && $v['refund_minor']<=$o->total_minor,422,'Invalid refund amount or state.');$data+=['status'=>'approved','refund_minor'=>$v['refund_minor']];}
 else {abort_unless($u->role==='admin',403);abort_unless($x->status==='approved',422);$data+=['status'=>'refunded','refund_reference'=>$v['refund_reference'],'restocked'=>(bool)($v['restock']??false)];if($data['restocked'])DB::table('offers')->where('id',$o->offer_id)->increment('quantity',$o->quantity,['in_stock'=>true]);}
 $ret->update($data);if($a==='complete') \App\Services\VendorFinance::refund($o,(int)$x->refund_minor);}
 DB::table('order_status_events')->insert(['order_id'=>$o->id,'actor_id'=>$u->id,'status'=>'return_'.$a,'created_at'=>now()]);return ['ok'=>true];},3);
 }
}
