<?php
namespace App\Http\Controllers;
use App\Catalog\Catalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class CommerceController extends Controller {
 private function user(){ $u=auth()->user(); abort_unless($u && $u->active && (bool)$u->demo === (bool)config('catalog.demo'),401); return $u; }
 public function checkout(Request $r, Catalog $catalog): array {
 $u=$this->user(); abort_unless($u->role==='customer',403);
 $v=$r->validate(['payment_method'=>'sometimes|in:cod,bkash,nagad','payment_reference'=>'nullable|string|max:80|regex:/^[A-Za-z0-9]+$/','request_key'=>'required|uuid','items'=>'required|array|min:1|max:30','items.*.price_minor'=>'sometimes|integer|min:1','items.*.delivery_minor'=>'sometimes|integer|min:0','items.*.offer_id'=>'required|integer|distinct','items.*.quantity'=>'required|integer|min:1|max:100','recipient'=>'required|string|max:120','phone'=>'required|string|max:40','address'=>'required|string|max:1000']);
 return DB::transaction(function() use($u,$v,$catalog){
 DB::table('users')->where('id',$u->id)->lockForUpdate()->first();
 $method=$v['payment_method']??'cod';
 $items=collect($v['items'])->sortBy('offer_id')->values();
 $prior=DB::table('orders')->where('user_id',$u->id)->where('request_key',$v['request_key'])->orderBy('offer_id')->get();
 if ($prior->isNotEmpty()) {
     $same=$items->count()===$prior->count() && $prior->every(function($order,$index) use($items,$v,$method) {
         $item=$items[$index];
         return (int)$order->offer_id===(int)$item['offer_id'] && (int)$order->quantity===(int)$item['quantity']
             && $order->recipient===$v['recipient'] && $order->phone===$v['phone'] && $order->address===$v['address']
             && $order->payment_method===$method && $this->matchesPrice($item,$order);
     });
     if ($same && $method!=='cod') {
         $reference=DB::table('manual_payments')->where('user_id',$u->id)->where('request_key',$v['request_key'])->value('reference');
         $same=$reference===strtoupper($v['payment_reference']??'');
     }
     abort_unless($same,409,'Checkout request already used for a different order. Check My orders.');
     return ['orders'=>$prior->pluck('id')];
 }
 $settings=PaymentController::settings();abort_unless(!empty($settings[$method]),422,'Payment method disabled.');abort_if($method!=='cod' && empty($v['payment_reference']),422,'Transaction reference required.');$ids=[];$grand=0;
 foreach($items as $item){$o=DB::table('offers')->where('id',$item['offer_id'])->lockForUpdate()->first();
 $live=$catalog->offers()->where('o.id',$item['offer_id'])->first(['p.name']);
 abort_unless($o && $live && in_array($o->purchase_type,['direct','vendor']) && $o->quantity >= $item['quantity'] && $o->delivery_minor !== null,422,'Offer unavailable or insufficient inventory.');
 abort_unless($this->matchesPrice($item,$o),409,'Price or delivery changed. Remove the item and add it again.');
 $n=$item['quantity'];$subtotal=$n*$o->price_minor;$total=$subtotal+$o->delivery_minor;$grand+=$total;
 $ids[]=DB::table('orders')->insertGetId(['user_id'=>$u->id,'store_id'=>$o->store_id,'offer_id'=>$o->id,'product_name'=>$live->name,'quantity'=>$n,'price_minor'=>$o->price_minor,'delivery_minor'=>$o->delivery_minor,'total_minor'=>$total,'commission_minor'=>$o->purchase_type==='vendor'?intdiv($subtotal*\App\Services\VendorFinance::rate(),10000):0,'purchase_type'=>$o->purchase_type,'recipient'=>$v['recipient'],'phone'=>$v['phone'],'address'=>$v['address'],'request_key'=>$v['request_key'],'payment_method'=>$method,'payment_status'=>$method==='cod'?'unpaid':'pending_verification','created_at'=>now(),'updated_at'=>now()]);
 DB::table('offers')->where('id',$o->id)->update(['quantity'=>$o->quantity-$n,'in_stock'=>$o->quantity>$n]);}
 if($method!=='cod'){ $ref=strtoupper($v['payment_reference']);abort_if(DB::table('manual_payments')->where('method',$method)->where('reference',$ref)->exists(),422,'Transaction reference already used.');DB::table('manual_payments')->insert(['user_id'=>$u->id,'request_key'=>$v['request_key'],'method'=>$method,'reference'=>$ref,'amount_minor'=>$grand,'created_at'=>now(),'updated_at'=>now()]);}return ['orders'=>$ids];},3);
 }
 private function matchesPrice(array $item, object $offer): bool
 {
     foreach (['price_minor','delivery_minor'] as $field) {
         if (isset($item[$field]) && (int)$item[$field] !== (int)$offer->$field) return false;
     }
     return true;
 }

 public function orders(): array {
    $u = $this->user();
    $q = DB::table('orders')->whereIn('store_id', DB::table('stores')->where('demo', config('catalog.demo'))->select('id'));
    if ($u->role === 'customer') {
        $q->where('user_id', $u->id);
    } elseif ($u->role === 'vendor') {
        $q->where('store_id', $u->store_id)->where('purchase_type', 'vendor');
    } else {
        abort_unless($u->role === 'admin', 403);
    }

    $filters = request()->validate([
        'q' => 'nullable|string|max:120',
        'order_status' => 'sometimes|in:all,pending,confirmed,processing,shipped,delivered,cancelled',
        'page' => 'sometimes|integer|min:1|max:1000000',
        'per_page' => 'sometimes|integer|in:25,50,100',
    ]);
    $term = trim($filters['q'] ?? '');
    if ($term !== '') {
        $q->where(function ($search) use ($term) {
            $like = '%'.$term.'%';
            $search->where('product_name', 'like', $like)->orWhere('recipient', 'like', $like)
                ->orWhere('phone', 'like', $like)->orWhere('tracking_number', 'like', $like);
            if (preg_match('/^#?([0-9]+)$/', $term, $matches)) {
                $search->orWhere('id', $matches[1]);
            }
        });
    }
    if (($filters['order_status'] ?? 'all') !== 'all') {
        $q->where('status', $filters['order_status']);
    }
    $size = (int) ($filters['per_page'] ?? 25);
    $total = (clone $q)->count();
    $page = min((int) ($filters['page'] ?? 1), max(1, (int) ceil($total / $size)));
    $orders = $q->orderByDesc('id')->forPage($page, $size)->get();
    $ids = $orders->pluck('id');
    $returns = DB::table('order_returns')->whereIn('order_id', $ids)->get()->keyBy('order_id');
    $events = DB::table('order_status_events')->whereIn('order_id', $ids)->orderBy('id')
        ->get(['order_id', 'status', 'created_at'])->groupBy('order_id');
    foreach ($orders as $order) {
        $order->return_request = $returns->get($order->id);
        $order->timeline = $events->get($order->id, []);
    }
    return compact('total', 'page', 'orders');
 }
 public function status(Request $r): array {$u=$this->user();abort_unless(in_array($u->role,['admin','vendor']),403);$v=$r->validate(['id'=>'required|integer','status'=>'required|in:confirmed,processing,shipped,delivered,cancelled','courier_id'=>'required_if:status,shipped|nullable|integer','tracking_number'=>'required_if:status,shipped|nullable|string|max:120']);return DB::transaction(function()use($u,$v){$q=DB::table('orders')->where('id',$v['id'])->whereIn('store_id',DB::table('stores')->where('demo',config('catalog.demo'))->select('id'));if($u->role==='vendor')$q->where('store_id',$u->store_id)->where('purchase_type','vendor');$o=$q->lockForUpdate()->firstOrFail();$allowed=['pending'=>['confirmed','cancelled'],'confirmed'=>['processing','shipped','cancelled'],'processing'=>['shipped','cancelled'],'shipped'=>['delivered']];abort_unless(in_array($v['status'],$allowed[$o->status]??[]),422,'Invalid transition.');abort_if($o->payment_method!=='cod' && ($o->payment_status!=='verified' || $v['status']==='cancelled'),422,'Manual payments require verification; paid cancellations require refund handling.');if($v['status']==='cancelled'){DB::table('offers')->where('id',$o->offer_id)->increment('quantity',$o->quantity,['in_stock'=>true]);}if($v['status']==='shipped'){$c=DB::table('couriers')->where('demo',config('catalog.demo'))->where('active',true)->where('id',$v['courier_id'])->first();abort_unless($c,422,'Select an active courier.');$q->update(['courier_id'=>$c->id,'courier_name'=>$c->name,'tracking_number'=>$v['tracking_number']]);}DB::table('order_status_events')->insert(['order_id'=>$o->id,'actor_id'=>$u->id,'status'=>$v['status'],'created_at'=>now()]);$q->update(['status'=>$v['status'],'payment_status'=>$v['status']==='delivered' && $o->payment_method==='cod'?'collected':$o->payment_status,'updated_at'=>now()]);if($v['status']==='delivered') \App\Services\VendorFinance::sale($o);return ['ok'=>true];});}
}
