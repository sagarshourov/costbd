<?php

namespace App\Catalog;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class Catalog
{
    public function products(): Builder
    {
        return DB::table('products as p')->join('categories as c', 'c.id', '=', 'p.category_id')
            ->whereNull('p.merged_into_id')->where('p.published', true)->where(fn($q)=>$q->whereNull('p.publish_at')->orWhere('p.publish_at','<=',now()));
    }

    public function stores(): Builder
    {
        return DB::table('stores as s')->where('s.active', true);
    }

    public function offers(): Builder
    {
        return $this->products()->join('variants as v', 'v.product_id', '=', 'p.id')
            ->join('offers as o', 'o.variant_id', '=', 'v.id')->join('stores as s', 's.id', '=', 'o.store_id')
            ->where('s.active', true)
            ->where('o.enabled', true)->where('o.in_stock', true)->where('o.price_minor', '>', 0)
            ->where(fn ($q) => $q->where(fn ($x) => $x->where('o.purchase_type','external')->where('o.fresh_until','>',now()))->orWhere(fn ($x) => $x->whereIn('o.purchase_type',['direct','vendor'])->where('o.quantity','>',0)))
            ->where(fn ($x) => $x->where('o.url','like','https://%')->orWhereIn('o.purchase_type',['direct','vendor']));
    }

    private function priced(Builder $q): Builder
    {
        return $q->select(['o.id as offer_id', 's.slug as store_slug', 's.name as store', 's.logo as store_logo', 'v.id as variant_id', 'v.sku', 'v.label',
            'p.name', 'p.image', 'p.slug', 'c.name as category', 'c.slug as category_slug', 'o.affiliate', 'o.purchase_type', 'o.quantity',
            'o.price_minor', 'o.original_minor', 'o.delivery_minor', 'o.observed_at'])
            ->selectRaw('case when v.id=(select min(v0.id) from variants v0 where v0.product_id=p.id) then 1 else 0 end as is_default')
            ->selectRaw('case when o.url is not null and o.url <> ? then 1 else 0 end as has_destination', [''])
            ->selectRaw('o.price_minor + o.delivery_minor as total_minor')
            ->selectRaw('case when o.deal_ends_at > ? and o.reference_minor > o.price_minor then o.reference_minor end as previous_minor', [now()]);
    }

    public function home(): array
    {
        // Select one eligible configuration per product before ranking its prices.
        $settings=Homepage::settings();
        $selected=[];
        $sections=[];
        foreach (['deals','list'] as $section) {
            $manual=($settings[$section]['mode']??'auto')==='manual';
            $query=$this->offers()->whereNull('v.merged_into_id');
            if(!$manual)$query->whereNotIn('p.id',$selected);
            if($section==='deals'&&!$manual&&($settings['list']['mode']??'auto')==='manual') $query->whereNotIn('p.id',array_slice($settings['list']['ids'],0,$settings['list']['limit']));
            if($section==='deals') $query->where('o.deal_ends_at','>',now())->whereColumn('o.reference_minor','>','o.price_minor');
            if (($settings[$section]['mode']??'auto')==='manual') $query->whereIn('p.id',$settings[$section]['ids']);
            $limit=max(0,min(100,(int)($settings[$section]['limit']??($section==='deals'?5:8))));
            $ids=(clone $query)->groupBy('p.id')->orderByRaw('max(o.observed_at) desc')->orderBy('p.id')->limit($manual?100:$limit)
                ->selectRaw('p.id as product_id,min(v.id) as variant_id')->get();
            if($manual){
                $order=array_flip($settings[$section]['ids']);
                $ids=$ids->sortBy(fn($row)=>$order[$row->product_id])->take($limit)->values();
            }
            $selected=array_merge($selected,$ids->pluck('product_id')->all());
            $ranked=$this->priced($query->whereIn('v.id',$ids->pluck('variant_id')))
                ->selectRaw('count(*) over (partition by v.id) as store_count')
                ->selectRaw('row_number() over (partition by v.id order by (o.delivery_minor is null), o.price_minor+o.delivery_minor, o.price_minor, o.id) as pos');
            $items=DB::query()->fromSub($ranked,'ranked')->where('pos',1)->orderByDesc('observed_at')->orderBy('variant_id')->get();
            if (($settings[$section]['mode']??'auto')==='manual') { $order=array_flip($settings[$section]['ids']); $items=$items->sortBy(fn($item)=>$order[$ids->firstWhere('variant_id',$item->variant_id)->product_id])->values(); }
            $sections[$section]=['items'=>$items,'total'=>$items->count()];
        }
        foreach(['hero','promo','benefits','categories','brands','coupons','stores'] as $key){
            $rows=Homepage::display($this,$key,$settings[$key]);
            if($key==='stores')$sections['homeStores']=$rows;
            elseif(in_array($key,['hero','promo','benefits','categories']))$sections['layout'][$key]=$rows->pluck('id');
            else $sections['layout'][$key]=$rows;
        }
        $sections['layout']['limits']=array_map(fn($s)=>(int)$s['limit'],$settings);
        $sections['layout']['manualDeals']=$settings['deals']['mode']==='manual';
        $section=$settings['comparisons'];
        $sections['comparisons']=[];
        if($section['limit']>0){
            $manual=$section['mode']==='manual';
            $variants=Homepage::comparisons($this);
            if($manual)$variants->whereIn('p.id',$section['ids']);
            $perProduct=DB::query()->fromSub($variants,'eligible')->select('eligible.*')
                ->selectRaw('row_number() over (partition by product_id order by sellers desc,last_seen desc,variant_id) as choice');
            $ids=DB::query()->fromSub($perProduct,'models')->where('choice',1)->orderByDesc('sellers')
                ->orderByDesc('last_seen')->orderBy('variant_id')->limit($manual?100:$section['limit'])->get();
            if($manual){
                $order=array_flip($section['ids']);
                $ids=$ids->sortBy(fn($item)=>$order[$item->product_id])->take($section['limit']);
            }
            $ranked=$this->priced($this->offers()->whereIn('v.id',$ids->pluck('variant_id')))
                ->selectRaw('count(*) over (partition by v.id) as store_count')
                ->selectRaw('row_number() over (partition by v.id order by (o.delivery_minor is null), o.price_minor+o.delivery_minor, o.price_minor, o.id) as pos');
            $best=DB::query()->fromSub($ranked,'r')->where('pos',1)->where('store_count','>',1)->get()->keyBy('variant_id');
            $sections['comparisons']=$ids->map(fn($row)=>$best->get($row->variant_id))->filter()->values();
        }
        return $sections;
    }

    public function browse(array $filters): array
    {
        if (!empty($filters['sku'])) $filters['sku']=CsvIdentity::publicSku($filters['sku']);
        $query = $this->offers();
        if (($filters['category'] ?? '') !== '') $query->whereIn('p.category_id', Categories::ids($filters['category']));
        foreach (['brand'=>'p.brand', 'store' => 's.slug', 'sku' => 'v.sku'] as $key => $column) {
            if (isset($filters[$key]) && $filters[$key] !== '') {
                $query->where($column, $filters[$key]);
            }
        }
        foreach (preg_split('/\s+/u', trim($filters['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            // Keep the original term for merchant-authored Bengali text. Also
            // match common category names and ASCII storage specifications.
            $aliases = config('catalog.search_aliases', []);
            $normalized = strtr($term, array_combine(mb_str_split('০১২৩৪৫৬৭৮৯'),range(0,9)));
            $terms = array_unique([$term, $aliases[$normalized] ?? $normalized]);
            $query->where(function ($sub) use ($terms) {
                foreach ($terms as $word) {
                    $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($word)).'%';
                    foreach (['p.name','c.name','v.label','s.name','p.brand','p.seo_tags'] as $col) {
                        $sub->orWhereRaw("lower($col) like ? escape '!'", [$pattern]);
                    }
                }
            });
        }
        if (isset($filters['min_price'])) $query->where('o.price_minor','>=',100*(int)$filters['min_price']);
        if (isset($filters['max_price'])) $query->where('o.price_minor','<=',100*(int)$filters['max_price']);
        if ($filters['deals'] ?? false) { $query->where('o.deal_ends_at','>',now())->whereColumn('o.reference_minor','>','o.price_minor'); }
        // Counting variants does not require computing a ranked row for every offer.
        $limit = (int) ($filters['limit'] ?? 12);
        $page = (int) ($filters['page'] ?? 1);
        $sort = $filters['sort'] ?? 'popular';
        $total = (clone $query)->distinct()->count('v.id');
        $result = ['items'=>[], 'pages'=>max(1, (int)ceil($total / $limit)), 'page'=>$page, 'total'=>$total];
        if (!$total || $page > $result['pages']) return $result;

        // Featured ordering uses variant id, so page first, then rank all matching stores
        // for those variants. Price ordering must still compare across the whole result.
        if ($sort === 'popular') {
            $ids = (clone $query)->distinct()->orderBy('v.id')->forPage($page, $limit)->pluck('v.id');
            $query->whereIn('v.id', $ids);
        }
        $ranked = $this->priced($query)
            ->selectRaw('count(*) over (partition by v.id) as store_count')
            ->selectRaw('row_number() over (partition by v.id order by (o.delivery_minor is null), o.price_minor+o.delivery_minor, o.price_minor, o.id) as pos');
        $best = DB::query()->fromSub($ranked, 'ranked')->where('pos', 1);
        if ($sort !== 'popular') {
            $best->orderByRaw('total_minor is null')->orderByRaw('coalesce(total_minor,price_minor) '.($sort === 'low' ? 'asc' : 'desc'));
        }
        if ($sort !== 'popular') $best->forPage($page, $limit);
        $result['items'] = $best->orderBy('variant_id')->get()->all();
        return $result;
    }

    public function detail(string $slug, ?string $sku): array
    {
        $slug=CsvIdentity::publicSlug($slug);
        if ($sku!==null) $sku=CsvIdentity::publicSku($sku);
        $old = DB::table('products')->where('slug',$slug)->first();
        if ($old?->merged_into_id) {
            $master = DB::table('products')->where('id',$old->merged_into_id)->first();
            abort_unless($master,404);
            if ($sku) {
                $alias=DB::table('variants')->where('sku',$sku)->where('product_id',$old->id)->first();
                if ($alias?->merged_into_id) $sku=DB::table('variants')->where('id',$alias->merged_into_id)->value('sku');
            }
            return $this->detail($master->slug,$sku);
        }
        $product = $this->products()->where('p.slug', $slug)
            ->first(['p.id', 'p.slug', 'p.name', 'p.brand', 'p.description', 'p.image', 'p.gallery', 'p.meta_title', 'p.meta_description', 'p.seo_tags', 'c.name as category', 'c.slug as category_slug']);
        abort_unless($product, 404);
        $product->gallery=json_decode($product->gallery??'[]',true)??[];
        $variants = DB::table('variants')->where('product_id', $product->id)->orderBy('id')->get(['id', 'sku', 'label', 'specs']);
        foreach ($variants as $i=>$variant) $variant->is_default=($i===0);
        $selected = $sku ? $variants->firstWhere('sku', $sku) : $variants->first();
        abort_unless($selected, 404);
        $offers = $this->priced($this->offers()->where('v.id', $selected->id))
            ->orderByRaw('o.delivery_minor is null, total_minor, o.price_minor, o.id')->get();
        $history = DB::table('price_observations')->whereIn('offer_id', $offers->pluck('offer_id'))
            ->where('observed_at', '>=', now()->subDays(30))->where('in_stock', true)
            ->selectRaw('date(observed_at) as day, min(price_minor) as price_minor')
            ->groupByRaw('date(observed_at)')->orderBy('day')->get();

        $relatedQuery = $this->offers()->where('c.slug', $product->category_slug)->where('p.id', '<>', $product->id)->whereNull('v.merged_into_id');
        $relatedIds = (clone $relatedQuery)->groupBy('p.id')->selectRaw('min(v.id) as variant_id')->orderByRaw('min(v.id)')->limit(8)->pluck('variant_id');
        $ranked = $this->priced($relatedQuery->whereIn('v.id', $relatedIds))
            ->selectRaw('count(*) over (partition by v.id) as store_count')
            ->selectRaw('row_number() over (partition by v.id order by o.delivery_minor is null, o.price_minor+o.delivery_minor, o.price_minor, o.id) as pos');
        $related = DB::query()->fromSub($ranked, 'ranked')->where('pos', 1)->orderBy('variant_id')->get();
        return ['related' => $related, 'product' => $product, 'variants' => $variants, 'selected' => $selected, 'specs' => json_decode($selected->specs),
            'offers' => $offers, 'history' => $history];
    }
}
