<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

final class AdminOverview
{
    public const STATUS = "case
        when o.enabled=0 then 'In review'
        when s.active=0 then 'Store paused'
        when p.published=0 then 'Hidden'
        when p.publish_at>? then 'Scheduled'
        when o.in_stock=0 or (o.purchase_type<>'external' and o.quantity<=0) then 'Out of stock'
        when o.price_minor<=0 or (o.purchase_type='external' and (o.url is null or o.url not like 'https://%')) then 'Needs edit'
        when o.purchase_type='external' and o.fresh_until<=? then 'Expired'
        else 'Live' end";

    public function read(): array
    {
        $products = DB::table('products')->whereNull('merged_into_id');
        $stores = DB::table('stores');
        $offers = DB::table('offers as o')
            ->join('stores as s', 's.id', '=', 'o.store_id')
            ->join('variants as v', 'v.id', '=', 'o.variant_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->whereNull('p.merged_into_id')->whereNull('v.merged_into_id');

        // One aggregate row for the catalog, even when it contains millions of prices.
        $now = now();
        $live = "(".self::STATUS.")='Live'";
        $totals = (clone $offers)->selectRaw(
            "count(case when $live then 1 end) as live_count,
             count(case when o.enabled=0 then 1 end) as pending_count", [$now,$now]
        )->first();
        $counts = [
            'products' => $products->count(),
            'stores' => (clone $stores)->where('active',true)->count(),
            'users' => DB::table('users')->count(),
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
            ->selectRaw(self::STATUS.' as offer_status',[$now,$now])
            ->selectRaw('case when o.fresh_until>? then 1 else 0 end as fresh',[$now])->limit(6)->get();
        return [
            'revision'=>'compact-admin-1', 'counts'=>$counts, 'stores'=>$preview, 'offers'=>$recent,
            'products'=>$products->whereIn('id',$recent->pluck('product_id'))->limit(6)->get(['id','slug','name']),
            'variants'=>[], 'users'=>[], 'vendors'=>[], 'categories'=>[], 'brands'=>[], 'events'=>[], 'match_requests'=>[],
        ];
    }
}
