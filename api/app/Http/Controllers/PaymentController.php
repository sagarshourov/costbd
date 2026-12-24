<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class PaymentController extends Controller {
 private function user(){ $u=auth()->user();abort_unless($u && $u->active && (bool)$u->demo===(bool)config('catalog.demo'),401);return $u; }
 public static function settings(): array {return (array)(DB::table('payment_settings')->where('demo',config('catalog.demo'))->first() ?? (object)['cod'=>true,'bkash'=>false,'nagad'=>false,'bkash_number'=>null,'nagad_number'=>null]);}
 public function methods(): array {$this->user();return self::settings();}
 public function save(Request $r): array {abort_unless($this->user()->role==='admin',403);$v=$r->validate(['cod'=>'required|boolean','bkash'=>'required|boolean','nagad'=>'required|boolean','bkash_number'=>'nullable|required_if:bkash,true,1|regex:/^01[0-9]{9}$/','nagad_number'=>'nullable|required_if:nagad,true,1|regex:/^01[0-9]{9}$/']);abort_unless($v['cod']||$v['bkash']||$v['nagad'],422,'Enable at least one method.');DB::table('payment_settings')->updateOrInsert(['demo'=>config('catalog.demo')],$v);return self::settings();}
 public function index(): array {abort_unless($this->user()->role==='admin',403);$pages=[];return ['payments'=>$this->pageRows(DB::table('manual_payments')->whereIn('user_id',DB::table('users')->where('demo',config('catalog.demo'))->select('id'))->orderByDesc('id'),'payments',$pages,['*']),'pages'=>$pages];}
 public function review(Request $r): array {$u=$this->user();abort_unless($u->role==='admin',403);$v=$r->validate(['id'=>'required|integer','status'=>'required|in:verified,rejected']);return DB::transaction(function()use($u,$v){$p=DB::table('manual_payments')->where('id',$v['id'])->whereIn('user_id',DB::table('users')->where('demo',config('catalog.demo'))->select('id'))->lockForUpdate()->firstOrFail();abort_unless($p->status==='pending',422,'Already reviewed.');$q=DB::table('orders')->where('user_id',$p->user_id)->where('request_key',$p->request_key);$orders=$q->lockForUpdate()->get();abort_unless($orders->isNotEmpty() && $orders->every(fn($o)=>$o->status==='pending'),422,'Orders no longer pending.');if($v['status']==='verified'){
     abort_unless((int)$orders->sum('total_minor')===(int)$p->amount_minor
         && $orders->every(fn($o)=>$o->payment_method===$p->method && $o->payment_status==='pending_verification'),
         409,'Payment does not match the order allocation.');
 }
 if($v['status']==='rejected'){foreach($orders as $o)DB::table('offers')->where('id',$o->offer_id)->increment('quantity',$o->quantity,['in_stock'=>true]);$q->update(['status'=>'cancelled','payment_status'=>'rejected','updated_at'=>now()]);}else{$q->update(['payment_status'=>'verified','updated_at'=>now()]);}DB::table('manual_payments')->where('id',$p->id)->update(['status'=>$v['status'],'reviewer_id'=>$u->id,'updated_at'=>now()]);return ['ok'=>true];});}
}
