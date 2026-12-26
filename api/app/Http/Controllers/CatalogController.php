<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Catalog\OfferDestination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogController extends Controller
{
    public function __construct(private Catalog $catalog) {}

    public function home(): array { return $this->catalog->home(); }

    public function storePage(string $slug): array {
        return (array)$this->catalog->stores()->where('s.slug',$slug)->firstOrFail(['name','slug','logo','page_description','banner_title','banner_text','cover_image','banner_image','show_banner','show_benefits','show_coupons']);
    }

    public function subscribe(Request $request): array
    {
        $v=$request->validate(['email'=>'required|email|max:254']);
        DB::table('newsletter_subscribers')->insertOrIgnore(['email'=>strtolower(trim($v['email'])),'subscribed_at'=>now()]);
        return ['ok'=>true];
    }

    public function brands()
    {
        // Each model counts once even with several variants and store offers.
        $counts = $this->catalog->offers()->whereNull('v.merged_into_id')
            ->selectRaw('p.brand, count(distinct p.id) as product_count')->groupBy('p.brand');
        return DB::table('brands as b')->where('b.active',true)
            ->leftJoinSub($counts, 'live', 'live.brand', '=', 'b.name')
            ->select('b.name','b.slug','b.logo')
            ->selectRaw('coalesce(live.product_count,0) as product_count')
            ->orderBy('b.name')->get();
    }

    public function brand(string $slug): array
    {
        return (array) DB::table('brands')->where('slug',$slug)->where('active',true)
            ->firstOrFail(['name','slug','logo']);
    }

    public function menu(): array
    {
        $categories = \App\Catalog\Categories::all();
        $stores = $this->catalog->stores()->orderBy('id')->get(['name', 'slug', 'logo']);

        $brands=$this->catalog->products()->distinct()->orderBy('p.brand')->pluck('p.brand');
        return [...(($social=FooterSettings::read()) ? ['social'=>$social] : []),'brands'=>$brands,'categories' => $categories, 'stores' => $stores];
    }

    public function index(Request $request): array
    {
        $data = $request->validate(['brand'=>'nullable|string|max:70','sku' => 'nullable|string|max:90', 'category' => 'nullable|string|max:80', 'store' => 'nullable|string|max:80', 'limit' => 'integer|min:1|max:48',
            'min_price'=>'nullable|integer|min:0|max:1000000000','max_price'=>'nullable|integer|min:0|max:1000000000', 'deals' => 'boolean', 'sort' => 'in:popular,low,high', 'q' => 'nullable|string|max:80', 'page' => 'integer|min:1|max:100000']);

        return $this->catalog->browse($data);
    }

    public function show(Request $request, string $slug): array
    {
        $request->validate(['sku' => 'nullable|string|max:90']);

        return $this->catalog->detail($slug, $request->query('sku'));
    }

    public function sitemap(): array
    {
        // The first variant uses the bare product URL, matching detail().
        $rows = $this->catalog->products()->join('variants as v','v.product_id','=','p.id')
            ->orderBy('p.id')->orderBy('v.id')->get(['p.slug','v.sku']);
        $slugs = $variants = [];
        $previous = null;
        foreach ($rows as $row) {
            if ($previous !== $row->slug) $slugs[] = $row->slug;
            else $variants[] = $row;
            $previous = $row->slug;
        }
        return compact('slugs','variants');
    }

    public function publisherVisit(string $code)
    {
        $link = DB::table("publisher_links as l")->join("affiliate_publishers as p", "p.id", "=", "l.publisher_id")->join("users as u", "u.id", "=", "p.user_id")->where("l.code", $code)->where("p.state", "approved")->where("u.active", true)->first(["l.id", "l.offer_id"]);
        abort_unless($link, 404);
        return $this->visit($link->offer_id, $link->id);
    }

    public function visit(int $id, ?int $publisherLink = null)
    {
        abort_unless($id>0,404);
        $o = $this->catalog->offers()->where('o.id', $id)->where('o.purchase_type','external')->first(['o.url', 's.host', 'o.affiliate', 'o.approved_affiliate_host']);
        abort_if(! $o || ! $o->url || ($publisherLink && !$o->affiliate), 404);
        OfferDestination::verify($o->url, $o->host, (bool) $o->affiliate, $o->approved_affiliate_host);
        $token=Str::uuid()->toString();
        if (!request()->isMethod('HEAD')) DB::table('outbound_clicks')->insert(['offer_id' => $id, 'publisher_link_id' => $publisherLink, 'event_id' => $token, 'occurred_at' => now()]);

        $url=$o->url;
        if ($o->affiliate && str_contains($url,'COSTBD_CLICK_TOKEN')) $url=str_replace('COSTBD_CLICK_TOKEN',$token,$url);
        // Give the browser the target only in Location, without a redirect HTML page.
        return response('', 302, [
            'Location' => $url,
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
