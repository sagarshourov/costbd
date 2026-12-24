<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
class PromotionController extends Controller {
 private function user($role){$u=Auth::user();abort_unless($u && $u->active && (bool)$u->demo===(bool)config('catalog.demo'),401);abort_unless($u->role===$role,403);return $u;}
 private function stores(){return DB::table('stores')->where('demo',config('catalog.demo'));}
 public function index(){
    $this->user('admin');
    $r=request()->validate(['tab'=>'sometimes|in:deals,coupons','page'=>'sometimes|integer|min:1|max:1000000','q'=>'nullable|string|max:120','coupon_status'=>'sometimes|in:all,active,scheduled,expired,disabled','per_page'=>'sometimes|integer|in:10,25,50,100']);
    $coupons=($r['tab']??'deals')==='coupons';
    $query=$coupons ? DB::table('coupons')->whereIn('store_id',$this->stores()->select('id'))->orderByDesc('id')
      : DB::table('offers as o')->join('variants as v','v.id','=','o.variant_id')->join('products as p','p.id','=','v.product_id')
        ->join('stores as s','s.id','=','o.store_id')->where('s.demo',config('catalog.demo'))->where('p.demo',config('catalog.demo'))
        ->select('o.id','o.store_id','p.name','v.label','o.price_minor','o.reference_minor','o.deal_ends_at','o.deal_evidence')->orderByDesc('o.id');
    if(!$coupons && !empty($r['q'])){
        $term='%'.trim($r['q']).'%';
        $query->where(fn($q)=>$q->where('p.name','like',$term)->orWhere('s.name','like',$term)->orWhere('v.sku','like',$term));
    }
    if ($coupons) {
        $term = trim($r['q'] ?? '');
        if ($term !== '') {
            $like = '%'.$term.'%';
            $query->where(fn($q) => $q->where('code','like',$like)->orWhere('terms','like',$like)
                ->orWhereIn('store_id',$this->stores()->where('name','like',$like)->select('id')));
        }
        $now = now();
        match ($r['coupon_status'] ?? 'all') {
            'disabled' => $query->where('active', false),
            'expired' => $query->where('active', true)->where('ends_at','<=',$now),
            'scheduled' => $query->where('active', true)->where('starts_at','>',$now),
            'active' => $query->where('active', true)->where('starts_at','<=',$now)->where('ends_at','>',$now),
            default => null,
        };
    }
    $size = $coupons ? (int)($r['per_page'] ?? 10) : 10;
    $total=(clone $query)->count();
    $page=min((int)($r['page']??1),max(1,(int)ceil($total/$size)));
    $rows=$query->forPage($page,$size)->get();
    $stores=$this->stores()->when(!$coupons,fn($q)=>$q->whereIn('id',$rows->pluck('store_id')))->get(['id','name']);
    return ['stores'=>$stores,'coupons'=>$coupons?$rows:[],'deals'=>$coupons?[]:$rows,'total'=>$total,'page'=>$page];
 }
 public function deal(Request $r){$u=$this->user('admin');$v=$r->validate(['id'=>'required|integer','remove'=>'sometimes|boolean','reference_minor'=>'required_unless:remove,true|nullable|integer|min:1|max:100000000000','deal_ends_at'=>'required_unless:remove,true|nullable|date|after:now','deal_evidence'=>'required_unless:remove,true|nullable|string|max:500']);DB::transaction(function()use($v,$u){$q=DB::table('offers')->where('id',$v['id'])->whereIn('store_id',$this->stores()->pluck('id'));$o=$q->lockForUpdate()->first();abort_unless($o,404);$remove=$v['remove']??false;abort_unless($remove||$v['reference_minor']>$o->price_minor,422,'Reference price must exceed current price.');$q->update($remove?['reference_minor'=>null,'deal_ends_at'=>null,'deal_evidence'=>null]:['reference_minor'=>$v['reference_minor'],'deal_ends_at'=>$v['deal_ends_at'],'deal_evidence'=>$v['deal_evidence']]);DB::table('panel_events')->insert(['user_id'=>$u->id,'action'=>'deal.updated','record_id'=>$o->id,'created_at'=>now()]);});return ['ok'=>true];}
 public function coupon(Request $r){$u=$this->user('admin');$v=$r->validate(['id'=>'nullable|integer','store_id'=>'required|integer','code'=>'required|string|max:80','terms'=>'required|string|max:500','starts_at'=>'required|date','ends_at'=>'required|date|after:starts_at','active'=>'required|boolean']);$ids=$this->stores()->pluck('id');abort_unless($ids->contains($v['store_id']),422);$id=$v['id']??null;unset($v['id']);$v['code']=strtoupper(trim($v['code']));$q=DB::table('coupons');abort_if((clone $q)->where('store_id',$v['store_id'])->where('code',$v['code'])->when($id,fn($q)=>$q->where('id','!=',$id))->exists(),422,'Duplicate coupon code.');if($id){abort_unless((clone $q)->where('id',$id)->whereIn('store_id',$ids)->exists(),404);$q->where('id',$id)->update($v+['updated_at'=>now()]);}else{$id=$q->insertGetId($v+['created_at'=>now(),'updated_at'=>now()]);}DB::table('panel_events')->insert(['user_id'=>$u->id,'action'=>'coupon.updated','record_id'=>$id,'created_at'=>now()]);return ['ok'=>true];}
 public function publicCoupons(Request $r){return DB::table('coupons as c')->join('stores as s','s.id','=','c.store_id')->where('s.demo',config('catalog.demo'))->where('s.active',true)->when($r->filled('store'),fn($q)=>$q->where('s.slug',$r->query('store')))->where('c.active',true)->where('starts_at','<=',now())->where('ends_at','>',now())->get(['c.code','c.terms','c.ends_at','s.name as store']);}
 public function alerts(){ $u=$this->user('customer');return ['alerts'=>DB::table('watchlist as w')->join('variants as v','v.id','=','w.variant_id')->join('products as p','p.id','=','v.product_id')->where('w.user_id',$u->id)->whereNotNull('w.target_minor')->get(['w.id','p.name','w.target_minor','w.alert_paused']),'notifications'=>DB::table('price_notifications as n')->join('variants as v','v.id','=','n.variant_id')->join('products as p','p.id','=','v.product_id')->where('n.user_id',$u->id)->orderByDesc('n.id')->limit(100)->get(['n.id','p.name','n.total_minor','n.is_read','n.created_at'])]; }
 public function alert(Request $r){$u=$this->user('customer');$v=$r->validate(['id'=>'required|integer','action'=>'required|in:pause,resume,delete,read']);if($v['action']==='read'){DB::table('price_notifications')->where('user_id',$u->id)->where('id',$v['id'])->update(['is_read'=>true]);}else{DB::table('watchlist')->where('user_id',$u->id)->where('id',$v['id'])->update(match($v['action']){'delete'=>['target_minor'=>null,'alert_reached'=>false],'pause'=>['alert_paused'=>true],default=>['alert_paused'=>false]});}return $this->alerts();}
}
