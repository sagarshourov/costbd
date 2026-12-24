<?php
namespace App\Catalog;
use Illuminate\Support\Facades\DB;
final class Homepage {
 public static function settings(): array {
  return json_decode(DB::table('homepage_settings')->where('demo',config('catalog.demo'))->value('settings') ?? '{}',true);
 }
 public static function lookup(Catalog $catalog,string $section) {
  return $section==='stores' ? $catalog->stores()->select('s.id','s.name','s.logo','s.slug') : $catalog->offers()->whereNull('v.merged_into_id')->when($section==='deals',fn($q)=>$q->where('o.deal_ends_at','>',now())->whereColumn('o.reference_minor','>','o.price_minor'))->select('p.id','p.name','p.image as logo')->distinct();
 }
}
