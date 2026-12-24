<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

final class AdminOverview
{
    public function read(bool $demo): array
    {
        $products = DB::table('products')->where('demo', $demo)->whereNull('merged_into_id');
        $stores = DB::table('stores')->where('demo', $demo);
        $offers = DB::table('offers as o')
            ->join('stores as s', 's.id', '=', 'o.store_id')
            ->join('variants as v', 'v.id', '=', 'o.variant_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('s.demo', $demo)->where('p.demo', $demo)
            ->whereNull('p.merged_into_id')->whereNull('v.merged_into_id');

        // One aggregate row for the catalog, even when it contains millions of prices.
        $now = now();
        $live = "o.enabled=1 and o.in_stock=1 and s.active=1 and p.published=1
                 and (p.publish_at is null or p.publish_at<=?)
                 and ((o.purchase_type='external' and o.fresh_until>?)
                      or (o.purchase_type in ('direct','vendor') and o.quantity>0))";
        $totals = (clone $offers)->selectRaw(
            "count(case when $live then 1 end) as live_count,
             count(case when o.enabled=0 then 1 end) as pending_count", [$now,$now]
        )->first();
        $counts = [
            'products' => $products->count(),
            'stores' => (clone $stores)->where('active',true)->count(),
            'users' => DB::table('users')->where('demo',$demo)->count(),
            'live' => (int)$totals->live_count,
            'pending' => (int)$totals->pending_count,
        ];
        $preview = $stores->orderBy('active')->orderBy('name')->orderBy('id')
            ->limit(6)->get(['id','name','active']);
        $activity = (clone $offers)->whereIn('o.store_id',$preview->pluck('id'))
            ->whereRaw($live,[$now,$now])->groupBy('o.store_id')
            ->selectRaw('o.store_id,count(*) as n')->limit(6)->pluck('n','store_id');
        foreach ($preview as $store) $store->live = (int)($activity[$store->id]??0);

        // Sort IDs first. Fetch presentation fields for only the six selected rows.
        $ids = (clone $offers)->orderByDesc('o.observed_at')->orderByDesc('o.id')
            ->limit(6)->pluck('o.id');
        $recent = $offers->whereIn('o.id',$ids)->orderByDesc('o.observed_at')->orderByDesc('o.id')
            ->select('o.id','o.store_id','o.price_minor','o.in_stock','o.enabled','o.observed_at',
                's.name as store','s.active','p.id as product_id','p.name','p.image','p.slug','p.published','v.label')
            ->selectRaw('case when o.fresh_until>? then 1 else 0 end as fresh',[$now])->limit(6)->get();
        return [
            'revision'=>'compact-admin-1', 'counts'=>$counts, 'stores'=>$preview, 'offers'=>$recent,
            'products'=>$products->whereIn('id',$recent->pluck('product_id'))->limit(6)->get(['id','slug','name']),
            'variants'=>[], 'users'=>[], 'vendors'=>[], 'categories'=>[], 'brands'=>[], 'events'=>[], 'match_requests'=>[],
        ];
    }
}
