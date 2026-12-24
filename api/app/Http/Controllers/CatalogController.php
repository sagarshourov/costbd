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

    public function menu(): array
    {
        $categories = DB::table('categories')->whereIn('id', $this->catalog->products()->select('p.category_id'))
            ->orderBy('id')->get(['slug', 'name', 'image']);
        $stores = $this->catalog->stores()->orderBy('id')->get(['name', 'slug', 'logo']);

        $brands=$this->catalog->products()->distinct()->orderBy('p.brand')->pluck('p.brand');
        return ['brands'=>$brands,'categories' => $categories, 'stores' => $stores, 'demo' => config('catalog.demo')];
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
        $link = DB::table("publisher_links as l")->join("affiliate_publishers as p", "p.id", "=", "l.publisher_id")->join("users as u", "u.id", "=", "p.user_id")->where("l.code", $code)->where("p.demo", config("catalog.demo"))->where("p.state", "approved")->where("u.active", true)->first(["l.id", "l.offer_id"]);
        abort_unless($link, 404);
        return $this->visit($link->offer_id, $link->id);
    }

    public function visit(int $id, ?int $publisherLink = null)
    {
        $o = $this->catalog->offers()->where('o.id', $id)->where('o.purchase_type','external')->first(['o.url', 's.host', 's.demo', 'o.affiliate', 'o.approved_affiliate_host']);
        abort_if(! $o || ! $o->url || ($publisherLink && !$o->affiliate), 404);
        // Fictional demo destinations must never be opened. Explicit real URLs are allowed.
        if ($o->demo) {
            $host = OfferDestination::host($o->url);
            abort_if(preg_match('/\.(example|test|invalid|localhost)$/i', $host) || in_array($host, ['example.com', 'example.org', 'example.net']), 404);
        }
        OfferDestination::verify($o->url, $o->host, (bool) $o->affiliate, $o->approved_affiliate_host);
        $token=Str::uuid()->toString();
        DB::table('outbound_clicks')->insert(['offer_id' => $id, 'publisher_link_id' => $publisherLink, 'event_id' => $token, 'occurred_at' => now()]);

        $url=$o->url;
        if ($o->affiliate && str_contains($url,'COSTBD_CLICK_TOKEN')) $url=str_replace('COSTBD_CLICK_TOKEN',$token,$url);
        return redirect()->away($url, 302, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
