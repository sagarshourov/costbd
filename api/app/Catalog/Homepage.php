<?php
namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

final class Homepage
{
    public const DEFAULTS = ['hero'=>3,'benefits'=>5,'list'=>8,'comparisons'=>3,'promo'=>3,
        'deals'=>5,'categories'=>16,'brands'=>8,'coupons'=>1,'stores'=>10];
    private const SLIDES = [1=>'Smarter Shopping',2=>'Top Tech Deals',3=>'Discover Stores'];
    private const FIXED = ['hero'=>self::SLIDES, 'promo'=>self::SLIDES,
        'benefits'=>[1=>'Delivery',2=>'Payment',3=>'Customer Care',4=>'Returns',5=>'Best Price']];

    public static function settings(): array
    {
        $saved=json_decode(DB::table('homepage_settings')->where('id',1)->value('settings') ?? '{}',true);
        $out=[];
        foreach(self::DEFAULTS as $key=>$limit){
            $out[$key]=($saved[$key]??[])+['mode'=>'auto','ids'=>[],'limit'=>$limit];
        }
        return $out;
    }

    public static function comparisons(Catalog $catalog)
    {
        return $catalog->offers()->whereNull('v.merged_into_id')
            ->groupBy('p.id','v.id')->havingRaw('count(distinct o.store_id) >= 2')
            ->selectRaw('p.id as product_id, v.id as variant_id, count(distinct o.store_id) as sellers, max(o.observed_at) as last_seen');
    }

    private static function query(Catalog $catalog,string $key)
    {
        if($key==='categories') return DB::table('categories as c')->leftJoin('categories as parent','parent.id','=','c.parent_id')
            ->select('c.id','c.name','c.slug','c.image','c.image as logo','c.sort_order','c.parent_id','parent.name as parent');
        if($key==='stores') return $catalog->stores()->select('s.id','s.name','s.slug','s.logo');
        if($key==='brands'){
            $counts=$catalog->offers()->whereNull('v.merged_into_id')->groupBy('p.brand')
                ->selectRaw('p.brand, count(distinct p.id) as product_count');
            return DB::table('brands as b')->where('b.active',true)->joinSub($counts,'live','live.brand','=','b.name')
                ->select('b.id','b.slug','b.name','b.logo','live.product_count');
        }
        if($key==='coupons') return DB::table('coupons as c')->join('stores as s','s.id','=','c.store_id')
            ->where('s.active',true)->where('c.active',true)->where('c.starts_at','<=',now())->where('c.ends_at','>',now())
            ->select('c.id','c.code as name','c.code','s.name as store','s.logo','c.ends_at');
        if($key==='comparisons') return DB::table('products as p')
            ->joinSub(self::comparisons($catalog),'matches','matches.product_id','=','p.id')
            ->select('p.id','p.name','p.image as logo')->distinct();
        return $catalog->offers()->whereNull('v.merged_into_id')
            ->when($key==='deals',fn($q)=>$q->where('o.deal_ends_at','>',now())->whereColumn('o.reference_minor','>','o.price_minor'))
            ->select('p.id','p.name','p.image as logo')->distinct();
    }

    public static function choices(Catalog $catalog,string $key,?array $ids=null,string $search='')
    {
        if($ids===[])return collect();
        if(isset(self::FIXED[$key])){
            return collect(self::FIXED[$key])->filter(fn($name,$id)=>($ids===null||in_array($id,$ids)) &&
                str_contains(strtolower($name),strtolower($search)))->map(fn($name,$id)=>(object)compact('id','name'))->values();
        }
        $q=DB::query()->fromSub(self::query($catalog,$key),'items');
        if($ids!==null)return $q->whereIn('id',$ids)->get();
        if($search!=='')$q->whereRaw("name like ? escape '!'",['%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%']);
        return $q->orderBy('name')->orderBy('id')->limit(40)->get();
    }

    public static function display(Catalog $catalog,string $key,array $section)
    {
        $limit=(int)$section['limit'];
        if(!$limit)return collect();
        if($section['mode']==='manual'){
            $ids=$section['ids'];
            $lookup=self::choices($catalog,$key,$ids)->keyBy('id');
            return collect($ids)->map(fn($id)=>$lookup->get($id))->filter()->take($limit)->values();
        }
        if(isset(self::FIXED[$key])){
            $items=self::choices($catalog,$key)->keyBy('id');
            return collect($key==='promo'?[2,3,1]:$items->keys())->take($limit)->map(fn($id)=>$items[$id]);
        }
        $q=self::query($catalog,$key);
        match($key){
            'categories'=>$q->orderByRaw('case when c.parent_id is null then 0 else 1 end')->orderBy('c.sort_order')->orderBy('c.id'),
            'brands'=>$q->orderByDesc('live.product_count')->orderBy('b.name'),
            'coupons'=>$q->orderBy('c.ends_at')->orderBy('c.id'),
            'stores'=>$q->orderBy('s.id'),
        };
        return $q->limit($limit)->get();
    }

    public static function manage(Request $r,Catalog $catalog): array
    {
        $settings=self::settings();
        if($r->isMethod('post')){
            $rules=[];
            foreach(self::DEFAULTS as $key=>$limit){
                if(!$r->has($key) && !in_array($key,['list','deals','stores']))continue;
                $max=isset(self::FIXED[$key])?count(self::FIXED[$key]):100;
                $rules[$key]='required|array:mode,ids,limit';
                $rules["$key.mode"]='required|in:auto,manual';
                $rules["$key.limit"]="required|integer|min:0|max:$max";
                $rules["$key.ids"]="present|array|list|max:$max";
                $rules["$key.ids.*"]='required|integer|distinct|min:1';
            }
            foreach($r->validate($rules) as $key=>$section){
                $ids=array_map('intval',$section['ids']);
                if($section['mode']==='manual' && $section['limit']>0){
                    $new=array_diff($ids,$settings[$key]['ids']);
                    abort_unless(self::choices($catalog,$key,$new)->count()===count($new),422,"Check unavailable items in $key.");
                }
                $settings[$key]=['mode'=>$section['mode'],'limit'=>(int)$section['limit'],'ids'=>$ids];
            }
            DB::table('homepage_settings')->upsert([['id'=>1,'settings'=>json_encode($settings),'created_at'=>now(),'updated_at'=>now()]],['id'],['settings','updated_at']);
        }
        $out=[];
        foreach($settings as $key=>$section){
            $rows=self::choices($catalog,$key,$section['ids'])->keyBy('id');
            $out[$key]=['mode'=>$section['mode'],'limit'=>$section['limit'],'items'=>array_map(
                fn($id)=>$rows->get($id)??['id'=>$id,'name'=>'Unavailable item #'.$id],$section['ids'])];
        }
        return $out;
    }
}
