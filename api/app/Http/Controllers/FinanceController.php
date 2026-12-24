<?php
namespace App\Http\Controllers;
use App\Services\VendorFinance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class FinanceController extends Controller {
 private function user(){ $u=auth()->user();abort_unless($u && $u->active && (bool)$u->demo===(bool)config('catalog.demo'),401);abort_unless(in_array($u->role,['admin','vendor']),403);return $u; }
 public function index(): array
 {
    $u=$this->user();
    $stores=DB::table('stores')->where('demo',config('catalog.demo'));
    if($u->role==='vendor') $stores->where('id',$u->store_id);
    $ids=(clone $stores)->select('id');
    $pages=[];
    $wallets=$this->pageRows((clone $stores)->orderBy('id'),'wallets',$pages,['id','name']);
    $walletIds=$wallets->pluck('id');
    $ledger=DB::table('vendor_ledger')->whereIn('store_id',$ids);
    $withdrawals=DB::table('vendor_withdrawals')->whereIn('store_id',$ids);
    $balances=(clone $ledger)->whereIn('store_id',$walletIds)->selectRaw('store_id,sum(amount_minor) as amount')->groupBy('store_id')->pluck('amount','store_id');
    $held=(clone $withdrawals)->whereIn('store_id',$walletIds)->whereIn('status',['requested','approved','paid'])
        ->selectRaw('store_id,sum(amount_minor) as amount')->groupBy('store_id')->pluck('amount','store_id');
    $pending=DB::table('orders')->whereIn('store_id',$walletIds)->where('purchase_type','vendor')
        ->whereIn('status',['pending','confirmed','processing','shipped'])->whereIn('payment_status',['unpaid','pending_verification','verified'])
        ->selectRaw('store_id,sum(total_minor-commission_minor) as amount')->groupBy('store_id')->pluck('amount','store_id');
    $events=$u->role==='admin'?$this->pageRows(DB::table('vendor_withdrawal_events')->whereIn('withdrawal_id',(clone $withdrawals)->select('id'))->orderByDesc('id'),'events',$pages):[];
    $withdrawals=$this->pageRows($withdrawals->orderByDesc('id'),'withdrawals',$pages);
    $ledger=$this->pageRows($ledger->orderByDesc('id'),'ledger',$pages);
    $names=$stores->whereIn('id',$withdrawals->pluck('store_id')->merge($ledger->pluck('store_id')))->pluck('name','id');
    foreach([$withdrawals,$ledger] as $rows) foreach($rows as $row) $row->store_name=$names[$row->store_id]??'';
    $wallets=$wallets->map(fn($s)=>['store_id'=>$s->id,'name'=>$s->name,'balance_minor'=>(int)($balances[$s->id]??0),
        'held_minor'=>(int)($held[$s->id]??0),'pending_minor'=>(int)($pending[$s->id]??0)]);
    return compact('events','withdrawals','ledger','wallets','pages')+['basis_points'=>VendorFinance::rate()];
 }
 public function save(Request $r): array {$u=$this->user();abort_unless($u->role==='admin',403);$v=$r->validate(['basis_points'=>'required|integer|min:0|max:10000']);DB::table('commission_settings')->upsert([['demo'=>config('catalog.demo'),'basis_points'=>$v['basis_points'],'created_at'=>now(),'updated_at'=>now()]],['demo'],['basis_points','updated_at']);return ['ok'=>true];}
 public function withdraw(Request $r): array {
 $u=$this->user();abort_unless($u->role==='vendor',403);
 $v=$r->validate(['amount_minor'=>'required|integer|min:1|max:100000000000','request_key'=>'required|string|max:64']);
 return DB::transaction(function()use($u,$v){
 $store=DB::table('stores')->where('demo',config('catalog.demo'))->where('id',$u->store_id)->lockForUpdate()->firstOrFail();
 $q=DB::table('vendor_withdrawals')->where('store_id',$store->id);
 $existing=(clone $q)->where('request_key',$v['request_key'])->first();
 if($existing){abort_unless((int)$existing->amount_minor===(int)$v['amount_minor'],409,'Request key already used.');return ['id'=>$existing->id];}
 $balance=(int)DB::table('vendor_ledger')->where('store_id',$store->id)->sum('amount_minor');
 $held=(int)(clone $q)->whereIn('status',['requested','approved','paid'])->sum('amount_minor');
 abort_if($v['amount_minor']>$balance-$held,422,'Insufficient available balance.');
 $id=DB::table('vendor_withdrawals')->insertGetId(['store_id'=>$store->id,'user_id'=>$u->id,'amount_minor'=>$v['amount_minor'],'request_key'=>$v['request_key'],'status'=>'requested','created_at'=>now(),'updated_at'=>now()]);return ['id'=>$id];
 });}
 public function review(Request $r): array {
 $u=$this->user();abort_unless($u->role==='admin',403);
 $v=$r->validate(['id'=>'required|integer','action'=>'required|in:approve,reject,paid','note'=>'required|string|max:500','payment_reference'=>'required_if:action,paid|nullable|string|max:120']);
 $candidate=DB::table('vendor_withdrawals')->where('id',$v['id'])->firstOrFail();
 return DB::transaction(function()use($u,$v,$candidate){
 $store=DB::table('stores')->where('id',$candidate->store_id)->where('demo',config('catalog.demo'))->lockForUpdate()->firstOrFail();
 $w=DB::table('vendor_withdrawals')->where('id',$v['id'])->lockForUpdate()->firstOrFail();
 $next=['approve'=>'approved','reject'=>'rejected','paid'=>'paid'][$v['action']];
 if($w->status===$next){abort_if($next==='paid' && $w->payment_reference!==$v['payment_reference'],409);return ['ok'=>true];}
 abort_unless(($w->status==='requested' && in_array($next,['approved','rejected'])) || ($w->status==='approved' && in_array($next,['paid','rejected'])),409,'Invalid withdrawal transition.');
 $update=['status'=>$next,'updated_at'=>now()];
 if($next!=='rejected'){
 $balance=(int)DB::table('vendor_ledger')->where('store_id',$store->id)->sum('amount_minor');
 $held=(int)DB::table('vendor_withdrawals')->where('store_id',$store->id)->whereIn('status',['requested','approved','paid'])->sum('amount_minor');
 abort_if($balance<$held,422,'Wallet no longer covers reserved funds; reconcile before proceeding.');
 }
 if($next==='approved')$update['approved_by']=$u->id;
 if($next==='paid'){abort_if((int)$w->approved_by===(int)$u->id,403,'A different administrator must record payment.');$update['payment_reference']=$v['payment_reference'];$update['paid_at']=now();}
 try {
     DB::table('vendor_withdrawals')->where('id',$w->id)->update($update);
 } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
     if ($next !== 'paid') throw $e;
     abort(409,'Payment reference already recorded.');
 }
 DB::table('vendor_withdrawal_events')->insert(['withdrawal_id'=>$w->id,'actor_id'=>$u->id,'from_status'=>$w->status,'to_status'=>$next,'note'=>$v['note'],'created_at'=>now()]);
 return ['ok'=>true];
 });}
}
