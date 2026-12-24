<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ShippingController extends Controller {
 private function user(){ $u=auth()->user();abort_unless($u && $u->active && (bool)$u->demo === (bool)config('catalog.demo'),401);return $u; }
 public function index(): array {$u=$this->user();abort_unless(in_array($u->role,['admin','vendor']),403);$q=DB::table('couriers')->where('demo',config('catalog.demo'));if($u->role!=='admin')$q->where('active',true);$pages=[];
 if($u->role==='admin'&&request()->has('couriers_page')){
     $couriers=$this->pageRows($q->orderBy('name')->orderBy('id'),'couriers',$pages);
     return compact('couriers','pages');
 }
 return ['couriers'=>$q->orderBy('name')->get()];}
 public function save(Request $r): array {$u=$this->user();abort_unless($u->role==='admin',403);$v=$r->validate(['id'=>'nullable|integer','name'=>'required|string|max:120','active'=>'required|boolean']);$q=DB::table('couriers')->where('demo',config('catalog.demo'));$duplicate=(clone $q)->where('name',$v['name']);if(!empty($v['id']))$duplicate->where('id','!=',$v['id']);abort_if($duplicate->exists(),422,'Courier name already exists.');$data=['name'=>$v['name'],'active'=>$v['active'],'updated_at'=>now()];if(!empty($v['id'])){ $q->where('id',$v['id'])->firstOrFail();$q->update($data);}else DB::table('couriers')->insert($data+['demo'=>config('catalog.demo'),'created_at'=>now()]);return ['ok'=>true];}
}
