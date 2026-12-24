<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Catalog\Catalog;
class PublisherController extends Controller {
 private function user(){ $u=auth()->user();abort_unless($u && $u->active && (bool)$u->demo===(bool)config('catalog.demo'),401);return $u; }
 private function accounts(){return DB::table('affiliate_publishers')->where('demo',config('catalog.demo'));}
 private function own(){ $u=$this->user();abort_unless($u->role==='customer',403);return $this->accounts()->where('user_id',$u->id); }
 public function apply(): array { $q=$this->own();$u=$this->user();DB::table('affiliate_publishers')->insertOrIgnore(['user_id'=>$u->id,'demo'=>config('catalog.demo'),'state'=>'pending','created_at'=>now(),'updated_at'=>now()]);return ['state'=>$q->value('state')]; }
 public function index(): array { $p=$this->own()->first();$links=$p?DB::table('publisher_links')->where('publisher_id',$p->id)->get():collect();$clicks=DB::table('outbound_clicks')->whereIn('publisher_link_id',$links->pluck('id'));$conversions=DB::table('affiliate_conversions as c')->join('outbound_clicks as k','k.id','=','c.click_id')->whereIn('k.publisher_link_id',$links->pluck('id'));return ['account'=>$p,'approved_minor'=>$p?(int)DB::table('affiliate_postings as a')->join('affiliate_conversions as c','c.id','=','a.conversion_id')->where('c.publisher_id',$p->id)->sum('a.publisher_minor'):0,'links'=>$links,'clicks'=>$clicks->count(),'conversions'=>$conversions->orderByDesc('c.id')->limit(100)->get(['c.id','c.state','c.order_minor','c.created_at','c.publisher_minor'])]; }
 public function link(Request $r,Catalog $catalog): array { $p=$this->own()->first();abort_unless($p && $p->state==='approved',403);$v=$r->validate(['offer_id'=>'required|integer|min:1']);abort_unless($catalog->offers()->where('o.id',$v['offer_id'])->where('o.affiliate',true)->where('o.purchase_type','external')->exists(),404);DB::table('publisher_links')->insertOrIgnore(['publisher_id'=>$p->id,'offer_id'=>$v['offer_id'],'code'=>(string)Str::uuid(),'created_at'=>now(),'updated_at'=>now()]);return ['link'=>DB::table('publisher_links')->where('publisher_id',$p->id)->where('offer_id',$v['offer_id'])->first()]; }
 public function admin(): array {abort_unless($this->user()->role==='admin',403);$pages=[];return ['accounts'=>$this->pageRows(DB::table('affiliate_publishers as p')->join('users as u','u.id','=','p.user_id')->where('p.demo',config('catalog.demo'))->orderByDesc('p.id'),'accounts',$pages,['p.id','p.state','u.name','u.email']),'pages'=>$pages];}
 public function review(Request $r): array {abort_unless($this->user()->role==='admin',403);$v=$r->validate(['id'=>'required|integer','state'=>'required|in:approved,rejected,suspended']);$q=$this->accounts()->where('id',$v['id']);abort_unless($q->exists(),404);$q->update(['state'=>$v['state'],'updated_at'=>now()]);return ['ok'=>true];}
}
