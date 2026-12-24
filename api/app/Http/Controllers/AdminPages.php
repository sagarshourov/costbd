<?php
namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

trait AdminPages
{
    private function adminPage(bool $demo, ?string $fixedTab = null): array
    {
        $params=request()->validate([
            'tab'=>'sometimes|in:overview,products,stores,brands,categories,users,vendors,events,matches,requests,editor',
            'page'=>'sometimes|integer|min:1|max:1000000','per_page'=>'sometimes|integer|in:10,25,50,100',
            'q'=>'nullable|string|max:120','id'=>'nullable|integer|min:1',
        ]);
        $tab=$fixedTab??$params['tab']??'overview';
        if($tab==='overview') return (new AdminOverview())->read($demo);
        $size=(int)($params['per_page']??25);
        $term=trim($params['q']??'');
        $paginate=function($query,array $fields) use($params,$term,$size){
            if($term!=='') $query->where(function($sub) use($fields,$term){
                foreach($fields as $field) $sub->orWhere($field,'like','%'.addcslashes($term,'%_\\').'%');
            });
            $total=(clone $query)->count();
            $pages=max(1,(int)ceil($total/$size));
            $page=min($pages,(int)($params['page']??1));
            return [compact('page','pages','total','size'),$query->forPage($page,$size)->get()];
        };
        $products=DB::table('products')->where('demo',$demo)->whereNull('merged_into_id');
        $stores=DB::table('stores')->where('demo',$demo);
        $users=DB::table('users')->where('demo',$demo);
        $variants=DB::table('variants as v')->join('products as p','p.id','=','v.product_id')
            ->where('p.demo',$demo)->whereNull('p.merged_into_id')->whereNull('v.merged_into_id');
        $offers=(clone $variants)->join('offers as o','o.variant_id','=','v.id')->join('stores as s','s.id','=','o.store_id')->where('s.demo',$demo);
        $prices=(clone $offers)->select('o.id','o.store_id','o.variant_id','o.in_stock','o.price_minor','o.original_minor','o.delivery_minor','o.enabled','o.url','o.affiliate','o.approved_affiliate_host','o.purchase_type','o.quantity','o.observed_at','s.name as store','s.active','v.label','v.sku','p.name','p.slug','p.published','p.image','p.id as product_id')
            ->selectRaw('case when o.fresh_until > ? then 1 else 0 end as fresh',[now()]);
        $data=array_fill_keys(['products','variants','offers','stores','users','brands','categories','vendors','events','match_requests'],[]);
        if($tab==='editor'){
            $id=$params['id']??0;
            $data['stores']=$stores->orderBy('name')->get(['id','name','active','logo','host']);
            $data['categories']=DB::table('categories')->orderBy('name')->get();
            $data['brands']=DB::table('brands')->where('demo',$demo)->orderBy('name')->get(['id','name','active']);
            if($id){
                $data['record']=$products->where('id',$id)->firstOrFail();
                $data['variants']=$variants->where('p.id',$id)->get(['v.id','v.label','v.sku','p.slug']);
                $data['offers']=$prices->where('p.id',$id)->get();
            }
            return $data;
        }
        if($tab==='matches'||$tab==='requests'){
            $requests=DB::table('product_match_requests')->where('demo',$demo);
            $data['pendingRequests']=(clone $requests)->where('status','pending')->count();
            if($tab==='requests'){
                [$data['meta'],$data['match_requests']]=$paginate($requests->orderByDesc('id'),['name','brand','label','status']);
                return $data;
            }
            // MySQL 8 computes duplicate groups before paging. Never hydrate the full catalog.
            $normalize=fn($col)=>"trim(regexp_replace(lower($col),'[^[:alnum:]]+',' '))";
            $n=$normalize('name'); $b=$normalize('brand');
            $model="case when left($n,char_length($b)+1)=concat($b,' ') then substring($n,char_length($b)+2) else $n end";
            if(DB::getDriverName()==='sqlite'){
                DB::connection()->getPdo()->sqliteCreateFunction('model_key',static function($name,$brand){
                    $clean=fn($s)=>trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',mb_strtolower($s)));
                    $prefix=$clean($brand).' ';
                    $value=$clean($name);
                    return str_starts_with($value,$prefix)?substr($value,strlen($prefix)):$value;
                },2);
                $model='model_key(name,brand)';
            }
            $keys=$products->select('id','published')->selectRaw("$model as model");
            $rank=DB::query()->fromSub($keys,'k')->select('id','published')
                ->selectRaw('min(case when published=1 then id end) over(partition by model) as master_id');
            $queue=DB::query()->fromSub($rank,'r')->where(fn($q)=>$q->where('r.published',false)->orWhereColumn('r.id','<>','r.master_id'));
            $stats=(clone $queue)->selectRaw('count(master_id) as suggested,count(*)-count(master_id) as pending')->first();
            $data['stats']=$stats;
            $queue->join('products as src','src.id','=','r.id')->leftJoin('products as dst','dst.id','=','r.master_id')
                ->select('src.*','r.master_id','dst.name as master_name','dst.brand as master_brand')->orderByDesc('src.id');
            [$data['meta'],$data['products']]=$paginate($queue,['src.name','src.brand','dst.name','dst.brand']);
            return $data;
        }
        [$query,$fields]=match($tab){
            'products'=>[$products->select('id','name','slug','brand','image','published')->orderByDesc('id'),['name','brand','slug','description']],
            'categories'=>[DB::table('categories')->orderBy('name')->orderBy('id'),['name','slug']],
            'brands'=>[DB::table('brands')->where('demo',$demo)->orderBy('name')->orderBy('id'),['name','slug']],
            'stores'=>[$stores->select('id','name','active','host','slug','logo')->orderBy('active')->orderBy('name')->orderBy('id'),['name','host','slug']],
            'users'=>[$users->select('id','name','email','role','active','store_id')->orderByDesc('id'),['name','email','role']],
            'vendors'=>[$users->where('role','vendor')->select('id','name','email','active','store_id','phone','business_address')->orderByDesc('id'),['name','email','phone']],
            'events'=>[DB::table('panel_events as e')->join('users as u','u.id','=','e.user_id')->where('u.demo',$demo)->select('e.id','e.action','e.record_id','e.created_at','u.name')->orderByDesc('e.id'),['u.name','e.action','e.created_at']],
        };
        [$data['meta'],$rows]=$paginate($query,$fields);
        $data[$tab]=$rows;
        $ids=$rows->pluck('id');
        if($tab==='products'){
            $counts=$variants->whereIn('v.product_id',$ids)->groupBy('v.product_id')->selectRaw('v.product_id,count(*) as n')->pluck('n','product_id');
            $names=$offers->whereIn('v.product_id',$ids)->groupBy('v.product_id')->selectRaw(DB::getDriverName()==='sqlite'?'v.product_id,group_concat(distinct s.name) as names':"v.product_id,group_concat(distinct s.name order by s.name separator ', ') as names")->pluck('names','product_id');
            foreach($rows as $row){$row->variant_count=$counts[$row->id]??0;$row->store_names=$names[$row->id]??'';}
        } elseif($tab==='stores'){
            $counts=$offers->whereIn('o.store_id',$ids)->groupBy('o.store_id')->selectRaw('o.store_id,count(*) as n')->pluck('n','store_id');
            foreach($rows as $row) $row->listing_count=$counts[$row->id]??0;
        } elseif(in_array($tab,['brands','categories'])){
            $by=$tab==='brands'?'brand':'category_id';
            $key=$tab==='brands'?'name':'id';
            $counts=$products->whereIn($by,$rows->pluck($key))->groupBy($by)->selectRaw("$by,count(*) as n")->pluck('n',$by);
            foreach($rows as $row) $row->product_count=$counts[$row->$key]??0;
        } elseif($tab==='vendors'){
            $data['stores']=$stores->whereIn('id',$rows->pluck('store_id'))->get(['id','name']);
        }
        return $data;
    }
}
