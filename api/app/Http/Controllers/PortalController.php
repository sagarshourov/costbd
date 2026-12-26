<?php

namespace App\Http\Controllers;

use App\Catalog\Catalog;
use App\Catalog\OfferDestination;
use App\Catalog\PriceWriter;
use App\Models\User;
use App\Services\Authenticator;
use App\Services\StoreLogo;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PortalController extends Controller
{
    use AdminPages, GoogleCustomers;
    private function current(): ?User
    {
        $u = Auth::user();
        if ($u && ! $u->active) {
            Auth::logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();

            return null;
        }

        return $u;
    }

    private function allow(string ...$roles): User
    {
        $u = $this->current();
        abort_unless($u, 401, 'Please sign in again.');
        abort_unless(in_array($u->role, $roles, true), 403, 'Access denied.');

        return $u;
    }

    private function event(string $action, int $id): void
    {
        DB::table('panel_events')->insert(['user_id' => Auth::id(), 'action' => $action, 'record_id' => $id, 'created_at' => now()]);
    }

    public function session(): array
    {
        $u = $this->current();
        $saved = $u?->role === 'customer' ? DB::table('watchlist as w')->join('variants as v', 'v.id', '=', 'w.variant_id')
            ->where('w.user_id', $u->id)->orderByDesc('w.id')->pluck('v.sku') : [];

        return ['google_enabled'=>(bool)$this->googleEnabled(), 'google_linked'=>(bool)$u?->google_sub,
            'google_only'=>(bool)$u?->google_only, 'requires_mfa'=>$u?->role==='admin' && !$u->otp_secret,'mfa'=>(bool)$u?->otp_secret,'has_recovery'=>(bool)$u?->recovery_hash,'user' => $u?->only(['name', 'email', 'role', 'id', 'phone', 'business_address']), 'csrf' => csrf_token(), 'saved' => $saved];
    }

    public function login(Request $r): array
    {
        abort_if(Auth::check(), 409, 'Sign out to switch accounts');
        $r->session()->forget('pending_login');
        $v = $r->validate(['email'=>'required|email|max:254','role'=>'required|in:customer,vendor,admin',
            'password'=>'required|string|max:128']);
        $u = User::where('email',strtolower($v['email']))->where('role',$v['role'])
            ->where('active',true)->first();
        $valid = Hash::check($v['password'], $u?->password ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
        if (!$u || !$valid) {
            if ($u) $this->audit($u,'Login failed');
            throw ValidationException::withMessages(['email'=>'Check the panel, email and password.']);
        }
        $user = DB::transaction(function () use ($u) {
            $locked = User::lockForUpdate()->findOrFail($u->id);
            abort_unless($locked->active && $locked->password === $u->password && $locked->role === $u->role
                && $locked->session_version == $u->session_version,401);
            if (!$locked->otp_secret) $this->audit($locked,'Signed in');
            return $locked;
        });

        return $this->challengeOrLogin($r, $user);
    }

    private function challengeOrLogin(Request $r, User $user): array
    {
        if ($user->otp_secret) {
            // This is still a guest session. Never keep the submitted password.
            $r->session()->regenerate(true);
            $r->session()->put('pending_login', [
                'id' => $user->id,
                'role' => $user->role,
                'version' => (int) $user->session_version,
                'expires' => now()->addMinutes(5)->timestamp,
            ]);
            return ['verification_required' => true, 'user' => null, 'csrf' => csrf_token()];
        }
        return $this->finishLogin($r, $user);
    }

    public function verifyLogin(Request $r): array
    {
        $pending = $r->session()->get('pending_login');
        $expired = 'Verification expired. Sign in again.';
        if (!$pending || Auth::check() || $pending['expires'] <= now()->timestamp) {
            $r->session()->forget('pending_login');
            abort(409, $expired);
        }
        $v = $r->validate(['code' => 'required|string|max:64']);
        $user = DB::transaction(function () use ($pending, $v) {
            $locked = User::lockForUpdate()->find($pending['id']);
            // Password and two-factor settings changes increment session_version.
            if (!$locked || !$locked->active || !$locked->otp_secret
                || $locked->role !== $pending['role']
                || (int) $locked->session_version !== $pending['version']) {
                return null;
            }
            if (!$this->consume($locked, $v['code'])) {
                $this->audit($locked, 'Two-factor challenge unsuccessful');
                return false;
            }
            $locked->save();
            $this->audit($locked, 'Signed in');
            return $locked;
        });
        if ($user === null) {
            $r->session()->forget('pending_login');
            abort(409, $expired);
        }
        if ($user === false) {
            throw ValidationException::withMessages(['code'=>'Enter a fresh authenticator code or your unused recovery code.']);
        }
        return $this->finishLogin($r, $user);
    }

    private function finishLogin(Request $r, User $user): array
    {
        $r->session()->invalidate();
        Auth::login($user);
        if ($user->wasChanged('recovery_hash')) $r->session()->put('recovered_until',time()+600);
        $r->session()->put('panel_version',(int)$user->session_version);
        $r->session()->regenerate();
        return $this->session();
    }

    private function audit(User $u, string $action): void
    {
        DB::table('panel_events')->insert(['user_id'=>$u->id,'action'=>$action,'record_id'=>$u->id,'created_at'=>now()]);
    }

    private function consume(User $user, string $code): bool
    {
        $step = Authenticator::verify(decrypt($user->otp_secret),$code,(int)$user->otp_step,time());
        if ($step !== null) {
            $user->otp_step = $step;
            return true;
        }
        if ($user->recovery_hash && hash_equals($user->recovery_hash,hash('sha256',$code))) {
            $user->recovery_hash = null;
            $this->audit($user,'Recovery code used');
            return true;
        }
        return false;
    }

    public function security(Request $r): array
    {
        $u = $this->allow('admin','vendor','customer');
        $v = $r->validate(['action'=>'required|in:start,enable,disable,replace',
            'current_password'=>'required|string|max:128|current_password','code'=>'nullable|string|max:64']);
        $action = $v['action'];
        if ($action === 'start') {
            abort_if($u->otp_secret,409);
            $key = Authenticator::generate();
            $r->session()->put('otp_setup',[$u->id,encrypt($key),time()+600]);
            return ['key'=>$key];
        }
        $recovery = bin2hex(random_bytes(16));
        DB::transaction(function () use ($u,$v,$r,$action,$recovery) {
            $locked = User::lockForUpdate()->findOrFail($u->id);
            abort_unless($locked->active && $locked->password === $u->password
                && $locked->session_version == $r->session()->get('panel_version',0),409);
            $code = $v['code'] ?? '';
            if ($action === 'enable') {
                $setup = $r->session()->get('otp_setup');
                abort_unless(!$locked->otp_secret && $setup && $setup[0] === $u->id && $setup[2]>=time(),422,'Restart setup.');
                $step = Authenticator::verify(decrypt($setup[1]),$code,-1,time());
                abort_if($step === null,422,'Check your authenticator code.');
                $locked->otp_secret = $setup[1];
                $locked->otp_step = $step;
            } else {
                $recovered = $action === 'disable' && !$locked->recovery_hash && $r->session()->get('recovered_until',0) > time();
                abort_unless($locked->otp_secret && ($recovered || $this->consume($locked,$code)),422,'Enter a fresh verification code.');
                if ($action === 'disable') {
                    $locked->otp_secret = null;
                    $locked->otp_step = -1;
                }
            }
            $locked->recovery_hash = $action === 'disable' ? null : hash('sha256',$recovery);
            $locked->session_version = (int)$locked->session_version + 1;
            $locked->save();
            $this->audit($locked,'Two-factor '.$action);
        });
        $r->session()->forget(['otp_setup','recovered_until']);
        $u->refresh();
        $r->session()->put('panel_version',(int)$u->session_version);
        $r->session()->regenerate();
        return $this->session()+['recovery'=>$action === 'disable' ? null : $recovery];
    }

    public function logout(Request $r): array
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return $this->session();
    }

    public function register(Request $r): array
    {
        $data = $r->validate(['name' => 'required|string|max:80', 'role' => 'required|in:vendor,customer',
            'email' => 'required|email|max:254|unique:users,email', 'password' => 'required|string|min:12|max:72|confirmed',
            'store' => 'required_if:role,vendor|nullable|string|max:70', 'host' => 'required_if:role,vendor|nullable|string|max:190']);
        $u = DB::transaction(function () use ($data) {
            $u = new User(['email' => strtolower($data['email']), 'name' => $data['name'], 'password' => $data['password']]);
            $u->role = $data['role'];
            if ($u->role === 'vendor') {
                $host = strtolower($data['host']);
                $slug = Str::slug($data['store']);
                abort_unless($slug && strlen($slug) <= 80 && str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME), 422, 'Enter a store name and a domain such as shop.example.');
                abort_if(DB::table('stores')->where('slug', $slug)->orWhere('host', $host)->exists(), 422, 'This store is already registered.');
                $u->store_id = DB::table('stores')->insertGetId(['name' => $data['store'], 'slug' => $slug, 'host' => $host, 'active' => false]);
            }
            $u->save();

            return $u;
        });
        $r->session()->invalidate();
        Auth::login($u);
        $r->session()->regenerate();

        return $this->session();
    }

    public function storePage(Request $r): array
    {
        $u=$this->allow('vendor');
        abort_unless($u->store_id,403);
        $q=DB::table('stores')->where('id',$u->store_id);
        if ($r->isMethod('get')) return (array)$q->firstOrFail(['name','slug','logo','page_description','banner_title','banner_text','cover_image','banner_image','show_banner','show_benefits','show_coupons']);
        $v=$r->validate(['page_description'=>'nullable|string|max:2000','banner_title'=>'nullable|string|max:150','banner_text'=>'nullable|string|max:300','show_banner'=>'required|boolean','show_benefits'=>'required|boolean','show_coupons'=>'required|boolean','store_id'=>'prohibited','cover_file'=>'nullable|image|mimes:jpeg,png,webp|max:2048|dimensions:max_width=4096,max_height=4096','banner_file'=>'nullable|image|mimes:jpeg,png,webp|max:2048|dimensions:max_width=4096,max_height=4096','remove_cover'=>'sometimes|boolean','remove_banner'=>'sometimes|boolean']);
        $change=collect($v)->only(['page_description','banner_title','banner_text','show_banner','show_benefits','show_coupons'])->all();
        $created=[]; $directory=config('catalog.logo_directory',public_path('uploads'));
        try {
            foreach (['cover','banner'] as $key) {
                $file=$r->file($key.'_file');
                abort_if($file && $r->boolean('remove_'.$key),422,'Choose upload or removal, not both.');
                if ($r->boolean('remove_'.$key)) $change[$key.'_image']=null;
                if ($file) { $name='store-page-'.Str::uuid().'.'.$file->extension(); $created[]=$directory.'/'.$name; $file->move($directory,$name); chmod($directory.'/'.$name,0644); $change[$key.'_image']='/uploads/'.$name; }
            }
            return StoreLogo::save($r,false,function(array $logo) use($q,$change,$directory) {
                $old=(clone $q)->lockForUpdate()->firstOrFail();
                $q->update($change+$logo);
                foreach (['cover_image','banner_image'] as $key) if(array_key_exists($key,$change) && $old->$key!==$change[$key] && preg_match('~^/uploads/store-page-[a-f0-9-]{36}\\.(jpg|jpeg|png|webp)$~D',$old->$key??'')) DB::afterCommit(fn()=>\Illuminate\Support\Facades\File::delete($directory.'/'.basename($old->$key)));
                return [(array)$q->firstOrFail(['name','slug','logo','page_description','banner_title','banner_text','cover_image','banner_image','show_banner','show_benefits','show_coupons']),$old->logo];
            });
        } catch (\Throwable $e) { foreach($created as $path) \Illuminate\Support\Facades\File::delete($path); throw $e; }
    }

    public function profile(Request $r): array
    {
        $u = $this->allow('admin', 'customer', 'vendor');
        $v = $r->validate(['name' => 'required|string|max:80', 'password' => 'nullable|string|min:12|max:72|confirmed', 'current_password' => $u->google_only ? 'prohibited' : 'required_with:password|nullable|current_password']);
        $vendor = $u->role === 'vendor';
        $contact = $vendor ? $r->validate([
            'phone'=>'nullable|string|max:40', 'business_address'=>'nullable|string|max:500',
            'store_name'=>'sometimes|required|string|max:70',
            'store_id'=>'prohibited', 'host'=>'prohibited', 'active'=>'prohibited', 'slug'=>'prohibited',
        ]) : [];
        if ($u->role === 'customer') {
            $contact = $r->validate(['phone'=>'sometimes|nullable|string|max:40', 'business_address'=>'sometimes|nullable|string|max:500']);
        }
        if (!$vendor) {
            $r->validate(['store_name'=>'prohibited','logo_file'=>'prohibited','remove_logo'=>'prohibited','logo'=>'prohibited']);
        }
        return StoreLogo::save($r, false, function (array $change) use ($vendor, $contact, $u, $v, $r) {
            $old = null;
            if ($vendor) {
                if (isset($contact['store_name'])) {
                    $change['name'] = $contact['store_name'];
                    unset($contact['store_name']);
                }
                if ($change) {
                    $store = DB::table('stores')
                        ->where('id', $u->store_id)->lockForUpdate()->firstOrFail();
                    $old = $store->logo;
                    if (isset($change['name']) && $change['name'] !== $store->name) {
                        abort_if(DB::table('stores')->where('id','!=',$store->id)
                            ->where(fn ($q) => $q->where('name',$change['name'])->orWhere('slug',Str::slug($change['name'])))
                            ->exists(),422,'Store name already exists.');
                    }
                    DB::table('stores')->where('id', $store->id)->update($change);
                    $this->event('Updated store profile', $store->id);
                }
            }
            foreach ($contact as $key=>$value) $u->$key=$value;
            $u->name = $v['name'];
            if (! empty($v['password'])) {
                if ($u->google_only) {
                    abort_unless($u->role==='customer' && $u->google_sub && $r->session()->pull('google_password_until',0)>time()
                        && User::whereKey($u->id)->where('google_only',true)->lockForUpdate()->first(),
                        422,'Sign in with Google again before setting your first password.');
                    $u->google_only = false;
                }
                $u->session_version = (int)$u->session_version + 1;
                $r->session()->put('panel_version',$u->session_version);
                $this->audit($u,'Password changed');
                $u->password = $v['password'];
                DB::table('sessions')->where('user_id', $u->id)->where('id', '!=', $r->session()->getId())->delete();
                $r->session()->regenerate();
            }
            $u->save();
            return [$this->session(), $old];
        });
    }

    public function homepage(Request $r, Catalog $catalog): array
    {
        $this->allow('admin');
        return \App\Catalog\Homepage::manage($r,$catalog);
    }

    public function homepageSearch(Request $r, Catalog $catalog): array
    {
        $this->allow('admin');
        $v=$r->validate(['section'=>'required|in:'.implode(',',array_keys(\App\Catalog\Homepage::DEFAULTS)), 'q'=>'nullable|string|max:100']);
        return ['items'=>\App\Catalog\Homepage::choices($catalog,$v['section'],null,$v['q']??'')];
    }

    public function adminSummary(AdminOverview $overview): array
    {
        $this->allow('admin');
        return $overview->read();
    }

    public function adminProducts(): array
    {
        $this->allow('admin');
        request()->validate(['per_page'=>'sometimes|integer|in:25,50,100']);
        $result = $this->adminPage('products');
        return ['products'=>$result['products'], 'meta'=>$result['meta']];
    }

    public function adminRecords(): array
    {
        $this->allow('admin');
        return $this->adminPage();
    }

    public function dashboard(Catalog $catalog): array
    {
        $u = $this->allow('admin', 'customer', 'vendor');
        if ($u->role === 'customer') {
            $items = DB::table('watchlist as w')->join('variants as v', 'w.variant_id', '=', 'v.id')->join('products as p', 'v.product_id', '=', 'p.id')
                ->where('w.user_id', $u->id)->orderByDesc('w.id')
                ->get(['w.target_minor', 'v.id', 'v.sku', 'v.label', 'p.slug', 'p.name', 'p.image', 'p.published']);
            $prices = $catalog->offers()->whereIn('v.id', $items->pluck('id'))->whereNotNull('o.delivery_minor')
                ->selectRaw('v.id,min(o.price_minor+o.delivery_minor) as total')->groupBy('v.id')->pluck('total', 'v.id');
            foreach ($items as $item) {
                $item->total = $prices[$item->id] ?? null;
            }

            return ['items' => $items];
        }
        $admin = $u->role === 'admin';
        if ($admin) return $this->adminPage();
        if (! $admin) {
            abort_unless($u->store_id, 403);
        }
        $stores = DB::table('stores')->when(! $admin, fn ($q) => $q->where('id', $u->store_id))
            ->orderBy('active')->orderBy('name')->get(['id', 'name', 'slug', 'host', 'active', 'logo']);
        $offers = DB::table('offers as o')->join('stores as s', 'o.store_id', '=', 's.id')->join('variants as v', 'o.variant_id', '=', 'v.id')
            ->join('products as p', 'v.product_id', '=', 'p.id')->whereIn('o.store_id', $stores->pluck('id'))
            ->orderBy('o.enabled')->orderByDesc('o.observed_at')
            ->select(['o.id', 'o.store_id', 'o.variant_id', 'o.in_stock', 'o.price_minor', 'o.original_minor', 'o.delivery_minor', 'o.enabled', 'o.url', 'o.affiliate', 'o.approved_affiliate_host', 'o.purchase_type', 'o.quantity', 'o.observed_at',
                's.name as store', 's.active', 'v.label', 'v.sku', 'p.name', 'p.slug', 'p.published', 'p.image'])
            ->selectRaw('case when o.fresh_until > ? then 1 else 0 end as fresh', [now()])
            ->selectRaw('(select count(*) from outbound_clicks x where x.offer_id=o.id) as clicks')->get();
        $variants = DB::table('variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->whereNull('p.merged_into_id')->whereNull('v.merged_into_id')
            ->when(!$admin, fn($q)=>$q->where(fn($x)=>$x->where('p.store_id',$u->store_id)->orWhereExists(fn($z)=>$z->selectRaw('1')->from('offers')->whereColumn('offers.variant_id','v.id')->where('offers.store_id',$u->store_id))))->orderBy('p.name')
            ->get(['p.name', 'p.brand', 'p.image', 'v.id', 'v.label', 'v.sku', 'p.slug']);
        $data = compact('stores', 'offers', 'variants');
        $data['products']=DB::table('products')->whereNull('merged_into_id')->when(!$admin,fn($q)=>$q->where(fn($x)=>$x->where('store_id',$u->store_id)->orWhereIn('id',DB::table('variants')->join('offers','offers.variant_id','=','variants.id')->where('offers.store_id',$u->store_id)->select('variants.product_id'))))->orderBy('name')->get();
        $data['brands']=DB::table('brands')->orderBy('name')->get();
        $data['categories']=\App\Catalog\Categories::all();
        return $data;
    }

    public function watch(Request $r): array
    {
        $u = $this->allow('customer');
        $v = $r->validate(['sku' => 'required|string|max:90', 'remove' => 'sometimes|boolean', 'target_minor' => 'nullable|integer|min:1|max:100000000000']);
        DB::transaction(function () use ($u, $v) {
            DB::table('users')->where('id', $u->id)->lockForUpdate()->first();
            $item = DB::table('variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
                ->where('v.sku', \App\Catalog\CsvIdentity::publicSku($v['sku']))->first(['v.id', 'p.published']);
            abort_unless($item, 404);
            $key = ['user_id' => $u->id, 'variant_id' => $item->id];
            $match = DB::table('watchlist')->where($key);
            if ($v['remove'] ?? false) {
                $match->delete();

                return;
            }
            abort_unless($item->published, 422, 'This item is no longer listed.');
            if (! $match->exists()) {
                abort_if(DB::table('watchlist')->where('user_id', $u->id)->count() >= 50, 422, 'Your list is full. Remove an item first.');
                DB::table('watchlist')->insert($key + ['created_at' => now(), 'updated_at' => now(), 'target_minor' => $v['target_minor'] ?? null]);
            } elseif (array_key_exists('target_minor', $v) && (int)$match->value('target_minor') !== (int)$v['target_minor']) {
                $match->update(['target_minor' => $v['target_minor'], 'alert_reached' => false, 'alert_paused' => false, 'updated_at' => now()]);
            }
        });

        return $this->session();
    }

    public function offer(Request $r, PriceWriter $writer): array
    {
        $u = $this->allow('admin', 'vendor');
        $v = $r->validate(['purchase_type' => 'sometimes|in:external,direct,vendor', 'quantity' => 'nullable|integer|min:0|max:1000000', 'id' => 'nullable|integer', 'variant_id' => 'required|integer', 'store_id' => 'required|integer',
            'original_minor'=>'nullable|integer|min:1|max:100000000000|gte:price_minor', 'price_minor' => 'required|integer|min:1|max:100000000000', 'delivery_minor' => 'present|nullable|integer|between:0,100000000',
            'in_stock' => 'required|boolean', 'url' => 'nullable|string|url:https|max:2000', 'affiliate' => 'sometimes|boolean', 'approved_affiliate_host' => 'nullable|string|max:253']);

        return DB::transaction(function () use ($u, $v, $writer) {
            $admin = $u->role === 'admin';
            abort_unless($admin || $u->store_id == (int) $v['store_id'], 403);
            $store = DB::table('stores')->where('id', $v['store_id'])->lockForUpdate()->firstOrFail();
            abort_unless($admin || $store->active, 403, 'Your store needs approval.');
            $variant = DB::table('variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
                ->whereNull('p.merged_into_id')->whereNull('v.merged_into_id')->where('v.id', $v['variant_id'])->when(!$admin,fn($q)=>$q->where(fn($x)=>$x->where('p.store_id',$u->store_id)->orWhere('p.published',true)))->firstOrFail(['v.sku', 'v.id']);
            $old = empty($v['id']) ? null : DB::table('offers')->where('id', $v['id'])->where('store_id', $store->id)->where('variant_id', $variant->id)->lockForUpdate()->firstOrFail();
             $type = $v['purchase_type'] ?? $old?->purchase_type ?? 'external';
            abort_if(!$admin && $type === 'direct',403);
            abort_if(!$admin && $old && $old->purchase_type !== $type,403,'Ask an administrator to change purchase type.');
            abort_if($old && $old->purchase_type !== $type && DB::table('orders')->where('offer_id',$old->id)->exists(),422,'Cannot change purchase type after orders exist.');
            $internal = $type !== 'external';
            abort_if($internal && (!isset($v['quantity']) || $v['delivery_minor'] === null),422,'Quantity and delivery price required.');
            if ($internal) $v['in_stock'] = $v['quantity'] > 0;
            $url = $internal ? null : ($v['url'] ?? null);
            if (! $admin) {
                abort_if(! empty($v['approved_affiliate_host']) || ! empty($v['affiliate']), 403, 'Only administrators can approve affiliate links.');
                if ($old?->affiliate) {
                    // A vendor can update the price without editing the approved link.
                    abort_if(array_key_exists('url', $v) && $old->url !== $url, 403, 'Only an administrator may change an affiliate link.');
                    $url = $old->url;
                }
            }
            $affiliate = $admin ? (bool) ($v['affiliate'] ?? false) : (bool) $old?->affiliate;
            $approval = $admin ? ($v['approved_affiliate_host'] ?? null) : $old?->approved_affiliate_host;
            abort_unless($internal || $url, 422, 'A store product URL is required.');
            $host = $url ? OfferDestination::verify($url, $store->host, $affiliate, $approval) : null;
            $values = ['url' => $url, 'purchase_type'=>$type, 'quantity'=>$internal ? $v['quantity'] : 0];
            if(array_key_exists('original_minor',$v)) $values['original_minor']=$v['original_minor'];
            if ($internal) { $affiliate=false; $host=null; }
            if ($admin) {
                $values['affiliate'] = $affiliate;
                $values['approved_affiliate_host'] = $host;
            }
            if ($old) {
                if (! $admin && $old->url !== $url) {
                    $values['enabled'] = false;
                }
                $id = $old->id;
                $key = $old->external_key;
                DB::table('offers')->where('id', $id)->update($values);
            } else {
                abort_if(DB::table('offers')->where('store_id', $store->id)->where('variant_id', $variant->id)->exists(), 422, 'Your store already has this variant. Edit the existing offer.');
                $key = 'manual-'.Str::uuid();
                $id = DB::table('offers')->insertGetId($values + ['store_id' => $store->id, 'variant_id' => $variant->id, 'external_key' => $key, 'enabled' => $admin, 'price_minor' => 0, 'observed_at' => '2000-01-01 00:00:00', 'fresh_until' => '2000-01-01 00:00:00']);
            }
            $writer->record($store, $v + ['sku' => $variant->sku, 'external_key' => $key, 'observed_at' => now()->toIso8601ZuluString()]);
            $this->event('Saved offer', $id);

            return ['id' => $id];
        });
    }

    public function moderate(Request $r): array
    {
        $u = $this->allow('admin');
        if ($r->input('type') === 'offers') {
            $v = $r->validate([
                'active'=>'required|boolean', 'offers'=>'required|array|min:1|max:100',
                'offers.*.id'=>'required|integer|min:1|distinct',
                'offers.*.price_minor'=>'required|integer',
                'offers.*.url'=>'present|nullable|string|max:2000',
                'offers.*.variant_id'=>'required|integer',
                'offers.*.store_id'=>'required|integer',
            ]);
            return DB::transaction(function () use ($v) {
                $expected=collect($v['offers'])->keyBy('id');
                $rows=DB::table('offers as o')->join('variants as v','o.variant_id','=','v.id')
                    ->join('products as p','p.id','=','v.product_id')
                    ->whereNull('p.merged_into_id')->whereNull('v.merged_into_id')
                    ->whereIn('o.id',$expected->keys())->orderBy('o.id')->lockForUpdate()->get(['o.*']);
                abort_if($rows->count()!==$expected->count(),409,'Offer list changed. Refresh and review again.');
                foreach ($rows as $row) {
                    $old=$expected[$row->id];
                    abort_if($row->url!==$old['url'] || $row->price_minor!=$old['price_minor']
                        || $row->store_id!=$old['store_id'] || $row->variant_id!=$old['variant_id'],
                        409,'Price, link or assignment changed. Refresh and review again.');
                    if ($v['active']) {
                        abort_if($row->price_minor<=0,422,'Enter a positive price before approving.');
                        if ($row->purchase_type==='external') OfferDestination::host($row->url??'');
                    }
                    if ((bool)$row->enabled===(bool)$v['active']) continue;
                    DB::table('offers')->where('id',$row->id)->update(['enabled'=>$v['active']]);
                    $this->event($v['active']?'Approved offer':'Paused offer',$row->id);
                }
                return ['ok'=>true];
            });
        }
        $v = $r->validate(['type' => 'required|in:users,stores,products', 'id' => 'required|integer', 'active' => 'required|boolean']);
        $id = (int) $v['id'];
        $table = $v['type'];
        $query = DB::table($table)->where('id', $id);
        $record = $query->firstOrFail();
        abort_if($table === 'products' && $record->merged_into_id,422,'Merged products cannot be republished.');
        if ($table === 'users') {
            abort_if($id === $u->id || $record->role === 'admin', 403, 'Administrator access is protected.');
        }
        $column = ['products' => 'published'][$table] ?? 'active';
        DB::transaction(function () use ($query, $column, $v, $table, $id) {
            $query->update([$column => $v['active']]);
            if ($table === 'users' && ! $v['active']) {
                DB::table('sessions')->where('user_id', $id)->delete();
            }
            $this->event(($v['active'] ? 'Enabled ' : 'Disabled ').$table, $id);
        });

        return ['ok' => true];
    }

    public function brand(Request $r): array
    {
        $this->allow('admin');
        $v=$r->validate(['id'=>'nullable|integer|min:1','name'=>'required|string|max:70','active'=>'required|boolean']);
        return StoreLogo::save($r, true, function(array $change) use ($v) {
            $q=DB::table('brands');
            $old=empty($v['id'])?null:(clone $q)->where('id',$v['id'])->lockForUpdate()->firstOrFail();
            $slug=$old?->slug ?? (Str::slug($v['name']) ?: hash('sha256',$v['name']));
            $duplicate=(clone $q)->where(fn($qb)=>$qb->where('slug',$slug)->orWhere('name',$v['name']))
                ->when($old,fn($qb)=>$qb->where('id','!=',$old->id))->exists();
            abort_if($duplicate,422,'Brand already exists.');
            $data=['name'=>$v['name'],'slug'=>$slug,'active'=>$v['active'],'updated_at'=>now()] + $change;
            if ($old) {
                $id=$old->id;
                (clone $q)->where('id',$id)->update($data);
                if ($old->name !== $v['name']) DB::table('products')->where(fn($q) => $q->where('brand_id', $id)
                    ->orWhere(fn($legacy) => $legacy->whereNull('brand_id')->where('brand', $old->name)))
                    ->update(['brand'=>$v['name'], 'brand_id'=>$id]);
            } else {
                $id=$q->insertGetId($data+['created_at'=>now()]);
            }
            $this->event('Saved brand',$id);
            return [compact('id'), $old?->logo];
        }, 'brand');
    }

    public function store(Request $r): array
    {
        $this->allow('admin');
        $v=$r->validate(['id'=>'nullable|integer','name'=>'required|string|max:70','host'=>'required|string|max:190','active'=>'required|boolean']);
        $host=strtolower($v['host']);$slug=Str::slug($v['name']);
        abort_unless($slug && str_contains($host,'.') && filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME),422,'Enter a valid store domain.');
        return StoreLogo::save($r, true, function(array $change)use($v,$host,$slug){
            $old=empty($v['id'])?null:DB::table('stores')->where('id',$v['id'])->lockForUpdate()->firstOrFail();
            abort_if(DB::table('stores')->where(fn($q)=>$q->where('host',$host)->orWhere('slug',$slug))->when($old,fn($q)=>$q->where('id','!=',$old->id))->exists(),422,'Store already exists.');
            abort_if($old && $old->host!==$host && DB::table('offers')->where('store_id',$old->id)->exists(),422,'Cannot change domain while offers exist.');
            $data=['name'=>$v['name'],'host'=>$host,'active'=>$v['active']];
            $data += $change;
            if($old){$id=$old->id;DB::table('stores')->where('id',$id)->update($data);}else $id=DB::table('stores')->insertGetId($data+['slug'=>$slug]);
            $this->event('Saved store',$id);return [compact('id'), $old?->logo];
        });
    }
    public function vendor(Request $r): array
    {
        $this->allow('admin');
        $v=$r->validate(['id'=>'nullable|integer','name'=>'required|string|max:80','email'=>'required|email|max:254','password'=>'required_without:id|nullable|string|min:12|max:72','store_id'=>'required|integer','active'=>'required|boolean','phone'=>'nullable|string|max:40','business_address'=>'nullable|string|max:500']);
        return DB::transaction(function()use($v){
            $store=DB::table('stores')->where('id',$v['store_id'])->lockForUpdate()->firstOrFail();
            $u=empty($v['id'])?new User():User::where('role','vendor')->whereKey($v['id'])->firstOrFail();
            abort_if($u->exists && $u->store_id!=$store->id,422,'Existing vendor store ownership cannot be reassigned.');
            abort_if(User::where('store_id',$store->id)->where('role','vendor')->when($u->exists,fn($q)=>$q->where('id','!=',$u->id))->exists(),422,'Store already has a vendor.');
            $email=strtolower($v['email']);abort_if(User::where('email',$email)->when($u->exists,fn($q)=>$q->where('id','!=',$u->id))->exists(),422,'Email already exists.');
            foreach(['name','active','phone','business_address'] as $k) if(array_key_exists($k,$v)) $u->$k=$v[$k];
            $u->email=$email;$u->role='vendor';$u->store_id=$store->id;if(!empty($v['password']))$u->password=$v['password'];$u->save();
            if(!$u->active || !empty($v['password'])) DB::table('sessions')->where('user_id',$u->id)->delete();
            $this->event('Saved vendor',$u->id);return ['id'=>$u->id];
        });
    }

    public function category(Request $r): array
    {
        $this->allow('admin');
        if ($r->boolean('install_tree')) {
            $count=\App\Catalog\Categories::install();
            $this->event('Installed category tree',0);
            return compact('count');
        }
        $v=$r->validate([
            'id'=>'nullable|integer|min:1',
            'parent_id'=>'nullable|integer|min:1',
            'sort_order'=>'nullable|integer|min:0|max:65535',
            'name'=>'required|string|max:70',
            'image'=>['nullable','regex:~^/(?:favicon[.]svg|images/[a-zA-Z0-9_-]+[.](?:webp|png|jpg))$~'],
        ]);
        $id=\App\Catalog\Categories::save($v);
        $this->event(empty($v['id'])?'Created category':'Edited category',$id);
        return compact('id');
    }

    public function vendorMatches(Request $request): array
    {
        $user = $this->allow('vendor');
        abort_unless($user->store_id && DB::table('stores')
            ->where('id',$user->store_id)->exists(), 403);
        $input = $request->validate([
            'q'=>'nullable|string|max:100',
            'tab'=>'sometimes|in:all,pending,approved,rejected',
            'page'=>'sometimes|integer|min:1|max:1000000',
            'per_page'=>'sometimes|integer|in:25,50,100',
        ]);
        $page = (int)($input['page'] ?? 1);
        $catalog = DB::table('variants as v')->join('products as p','p.id','=','v.product_id')
            ->whereNull('p.merged_into_id')->whereNull('v.merged_into_id')
            ->where('p.published',true)->where(fn($q)=>$q->whereNull('p.publish_at')->orWhere('p.publish_at','<=',now()))
            ->select('v.id','v.sku','v.label','p.name','p.brand','p.slug','p.image');
        if ($request->has('q')) {
            $term = trim($input['q'] ?? '');
            if (mb_strlen($term)<2) return ['variants'=>[], 'more'=>false];
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $rows = $catalog->where(function($q) use ($like) {
                foreach (['p.name','p.brand','v.sku','v.label'] as $column) {
                    $q->orWhereRaw("$column LIKE ? ESCAPE '!'", [$like]);
                }
            })->orderBy('p.name')->orderBy('v.id')->offset(($page-1)*6)->limit(7)->get();
            return ['variants'=>$rows->take(6)->values(), 'more'=>$rows->count()>6];
        }
        $requests = DB::table('product_match_requests')->where('store_id',$user->store_id);
        $counts = (clone $requests)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n','status');
        $tab = $input['tab'] ?? 'all';
        if ($tab !== 'all') $requests->where('status',$tab);
        $total = (int)($tab === 'all' ? $counts->sum() : $counts->get($tab,0));
        $size = (int)($input['per_page'] ?? 25);
        $page = min($page,max(1,(int)ceil($total/$size)));
        $rows = $requests->orderByDesc('id')->forPage($page,$size)->get();
        $variants = $catalog->whereIn('v.id',$rows->pluck('variant_id')->filter())->get()->keyBy('id');
        foreach ($rows as $row) {
            $row->variant = $row->status === 'approved' ? $variants->get($row->variant_id) : null;
        }
        return ['requests'=>$rows, 'counts'=>$counts, 'total'=>$total, 'page'=>$page];
    }

    public function matchRequest(Request $r): array
    {
        $u=$this->allow('vendor');
        abort_unless(DB::table('stores')->where('id',$u->store_id)->where('active',true)->exists(),403);
        $v=$r->validate(['name'=>'required|string|max:100','brand'=>'required|string|max:70','label'=>'required|string|max:120']);
        $id=DB::table('product_match_requests')->insertGetId($v+['user_id'=>$u->id,'store_id'=>$u->store_id,'created_at'=>now(),'updated_at'=>now()]);
        return compact('id');
    }
    public function reviewMatch(Request $r): array
    {
        $this->allow('admin');
        $v=$r->validate(['id'=>'required|integer','status'=>'required|in:approved,rejected','variant_id'=>'required_if:status,approved|nullable|integer','note'=>'nullable|string|max:500']);
        return DB::transaction(function() use($v){
            $q=DB::table('product_match_requests')->where('id',$v['id'])->where('status','pending');
            $item=(clone $q)->lockForUpdate()->first(); abort_unless($item,422,'Request already reviewed or unavailable.');
            $variant=null;
            if($v['status']==='approved') {
                $variant=DB::table('variants as v')->join('products as p','p.id','=','v.product_id')->where('v.id',$v['variant_id'])->where('p.published',true)->where(fn($q)=>$q->whereNull('p.publish_at')->orWhere('p.publish_at','<=',now()))->whereNull('p.merged_into_id')->whereNull('v.merged_into_id')->first(['v.id','v.label','p.brand']);
                abort_unless($variant && \App\Catalog\ProductMatcher::normalize($variant->brand)===\App\Catalog\ProductMatcher::normalize($item->brand) && \App\Catalog\ProductMatcher::normalize($variant->label)===\App\Catalog\ProductMatcher::normalize($item->label),422,'Brand and variant must match exactly after normalization.');
            }
            $q->update(['status'=>$v['status'],'variant_id'=>$variant?->id,'note'=>$v['note']??null,'updated_at'=>now()]);
            $this->event('Reviewed product match',$item->id); return ['id'=>$item->id];
        });
    }

    public function autoMergeProduct(Request $r): array
    {
        $this->allow('admin');
        $v=$r->validate(['source_id'=>'required|integer']);
        $source=DB::table('products')->whereNull('merged_into_id')->where('published',false)->where('id',$v['source_id'])->firstOrFail();
        $matches=DB::table('products')->whereNull('merged_into_id')->where('published',true)->where('brand',$source->brand)->where('category_id',$source->category_id)->where('id','<>',$source->id)->get()->filter(fn($p)=>\App\Catalog\ProductMatcher::score($p->name,$source->name)===100);
        abort_unless($matches->count()===1,422,'No unique exact model match. Use manual merge.');
        return $this->mergeProduct(Request::create('/','POST',['source_id'=>$source->id,'target_id'=>$matches->first()->id]));
    }

    public function archiveVendorProduct(Request $r): array
    {
        $u=$this->allow('vendor');
        $v=$r->validate(['id'=>'required|integer']);
        abort_unless($u->store_id,403);
        DB::transaction(function() use($u,$v){
            $p=DB::table('products')->whereNull('merged_into_id')->where('id',$v['id'])->lockForUpdate()->firstOrFail();
            $q=DB::table('offers')->where('store_id',$u->store_id)->whereIn('variant_id',DB::table('variants')->where('product_id',$p->id)->select('id'));
            abort_unless($q->exists() || $p->store_id==$u->store_id,403);
            $q->update(['enabled'=>false]);
        });
        return ['ok'=>true];
    }

    public function bulkProducts(Request $r): array
    {
        $this->allow('admin');
        $v = $r->validate(['product_ids'=>'required|array|min:1|max:1000','product_ids.*'=>'required|integer|distinct','action'=>'required|in:publish,delete','confirmed'=>'required_if:action,delete|accepted']);
        $ids = array_map('intval', $v['product_ids']);
        return DB::transaction(function () use ($ids, $v) {
            $products = DB::table('products')->whereIn('id',$ids)->whereNull('merged_into_id')->orderBy('id')->lockForUpdate()->get();
            abort_unless($products->count() === count($ids), 422, 'Some selected products no longer exist. Refresh and try again.');
            if ($v['action'] === 'publish') {
                DB::table('products')->whereIn('id',$ids)->update(['published'=>true,'publish_at'=>null,'updated_at'=>now()]);
            } else {
                // Preserve merged aliases and financial records rather than destroying sales history.
                abort_if(DB::table('products')->whereIn('merged_into_id',$ids)->exists(),422,'A selected product has merged aliases. Hide it instead.');
                $variants = DB::table('variants')->whereIn('product_id',$ids)->lockForUpdate()->pluck('id');
                abort_if(DB::table('variants')->whereIn('merged_into_id',$variants)->whereNotIn('id',$variants)->exists(),422,'A selected variant has merged aliases. Hide the product instead.');
                $offers = DB::table('offers')->whereIn('variant_id',$variants)->lockForUpdate()->pluck('id');
                $clicks = DB::table('outbound_clicks')->whereIn('offer_id',$offers)->lockForUpdate()->pluck('id');
                abort_if(DB::table('orders')->whereIn('offer_id',$offers)->exists() || DB::table('affiliate_conversions')->whereIn('click_id',$clicks)->exists(),422,'Selected products include order or affiliate conversion history. Hide those products instead.');
                DB::table('outbound_clicks')->whereIn('offer_id',$offers)->delete();
                DB::table('publisher_links')->whereIn('offer_id',$offers)->delete();
                DB::table('price_observations')->whereIn('offer_id',$offers)->delete();
                DB::table('offers')->whereIn('id',$offers)->delete();
                foreach (['watchlist','price_notifications','product_match_requests'] as $table) {
                    DB::table($table)->whereIn('variant_id',$variants)->delete();
                }
                DB::table('variants')->whereIn('id',$variants)->update(['merged_into_id'=>null]);
                DB::table('variants')->whereIn('id',$variants)->delete();
                DB::table('products')->whereIn('id',$ids)->delete();
            }
            foreach ($ids as $id) $this->event($v['action']==='publish'?'Published product':'Deleted product',$id);
            return ['ok'=>true,'count'=>count($ids)];
        });
    }

    public function bulkMergeProducts(Request $r): array
    {
        $this->allow('admin');
        $v=$r->validate(['product_ids'=>'required|array|min:2|max:50','product_ids.*'=>'required|integer|distinct','target_id'=>'required|integer','confirmed'=>'accepted']);
        $ids=array_map('intval',$v['product_ids']); $target=(int)$v['target_id'];
        abort_unless(in_array($target,$ids,true),422,'Select a master from the selected products.');
        return DB::transaction(function() use($ids,$target){
            $products=DB::table('products')->whereNull('merged_into_id')->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($products->count()===count($ids) && $products->get($target)->published,422,'All products must be active and the master must be published.');
            foreach($ids as $id) if($id!==$target) $this->mergeProduct(Request::create('/','POST',['source_id'=>$id,'target_id'=>$target]));
            return ['id'=>$target,'merged_count'=>count($ids)-1];
        });
    }

    public function mergeProduct(Request $r): array
    {
        $this->allow('admin');
        $v = $r->validate(['source_id'=>'required|integer','target_id'=>'required|integer|different:source_id']);
        return DB::transaction(function () use ($v) {
            $products = DB::table('products')->whereIn('id',[$v['source_id'],$v['target_id']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $products->get($v['source_id']); $target = $products->get($v['target_id']);
            abort_unless($source && $target && !$source->merged_into_id && !$target->merged_into_id && $target->published,422,'Choose an active published master product.');
            $variants = DB::table('variants')->whereIn('product_id',[$source->id,$target->id])->whereNull('merged_into_id')->orderBy('id')->lockForUpdate()->get();
            foreach ($variants->where('product_id',$source->id) as $from) {
                $to = $variants->where('product_id',$target->id)->first(fn($x)=>mb_strtolower(trim($x->label))===mb_strtolower(trim($from->label)));
                if (!$to) { DB::table('variants')->where('id',$from->id)->update(['product_id'=>$target->id]); continue; }
                $a=json_decode($from->specs,true); $b=json_decode($to->specs,true); ksort($a); ksort($b);
                abort_unless($a===$b,422,'Matching labels have different specifications. Resolve them before merging.');
                $offers=DB::table('offers')->whereIn('variant_id',[$from->id,$to->id])->lockForUpdate()->get();
                abort_if($offers->where('variant_id',$from->id)->pluck('store_id')->intersect($offers->where('variant_id',$to->id)->pluck('store_id'))->isNotEmpty(),422,'Both configurations have an offer from the same store. Resolve the conflict before merging.');
                DB::table('offers')->where('variant_id',$from->id)->update(['variant_id'=>$to->id]);
                foreach (DB::table('watchlist')->where('variant_id',$from->id)->get() as $watch) {
                    $existing=DB::table('watchlist')->where('user_id',$watch->user_id)->where('variant_id',$to->id);
                    if (!$existing->exists()) DB::table('watchlist')->where('user_id',$watch->user_id)->where('variant_id',$from->id)->update(['variant_id'=>$to->id]);
                    else DB::table('watchlist')->where('user_id',$watch->user_id)->where('variant_id',$from->id)->delete();
                }
                // Retain the old variant for existing watchlists and historical references.
                DB::table('variants')->where('id',$from->id)->update(['merged_into_id'=>$to->id]);
                DB::table('variants')->where('merged_into_id',$from->id)->update(['merged_into_id'=>$to->id]);
            }
            DB::table('products')->where('id',$source->id)->update(['published'=>false,'merged_into_id'=>$target->id,'updated_at'=>now()]);
            DB::table('products')->where('merged_into_id',$source->id)->update(['merged_into_id'=>$target->id]);
            $this->event('Merged product',$source->id);
            return ['id'=>$target->id];
        });
    }

    public function productSearch(Request $r): array
    {
        $this->allow('admin');
        $v=$r->validate(['q'=>'required|string|min:2|max:100','merge_source'=>'nullable|integer']);
        $term='%'.addcslashes(trim($v['q']), '%_\\').'%';
        if($r->query('tab')==='variants'){
            return ['variants'=>DB::table('variants as v')->join('products as p','p.id','=','v.product_id')
                ->whereNull('p.merged_into_id')->whereNull('v.merged_into_id')
                ->where('p.published',true)->where(fn($q)=>$q->whereNull('p.publish_at')->orWhere('p.publish_at','<=',now()))
                ->where(fn($q)=>$q->where('p.name','like',$term)->orWhere('v.sku','like',$term))
                ->orderBy('p.name')->orderBy('v.id')->limit(50)->get(['v.id','v.label','v.sku','p.name'])];
        }
        return ['products'=>DB::table('products')->whereNull('merged_into_id')->when(!empty($v['merge_source']),fn($q)=>$q->where('published',true)->where('id','<>',$v['merge_source']))->where(function($q) use ($term){$q->where('name','like',$term)->orWhere('brand','like',$term)->orWhereExists(function($v) use ($term){$v->selectRaw('1')->from('variants')->whereColumn('variants.product_id','products.id')->whereNull('variants.merged_into_id')->where('sku','like',$term);});})->orderBy('name')->limit(12)->get()];
    }

    public function product(Request $r, PriceWriter $writer): array
    {
        $u=$this->allow('admin','vendor'); $admin=$u->role==='admin';
        if(!$admin) abort_unless($u->store_id && DB::table('stores')->where('id',$u->store_id)->where('active',true)->exists(),403);
        if (!$admin && $r->boolean('prices_only')) {
            $v=$r->validate(['id'=>'required|integer','store_offers'=>'required|json','removed_offers'=>'nullable|json']);
            $rows=json_decode($v['store_offers'],true); $removed=json_decode($v['removed_offers']??'[]',true);
            abort_unless(is_array($rows)&&array_is_list($rows)&&count($rows)<=500&&is_array($removed)&&array_is_list($removed)&&count($removed)<=500,422);
            return DB::transaction(function() use($v,$rows,$removed,$u,$writer){
                $product=DB::table('products')->whereNull('merged_into_id')->where('id',$v['id'])->lockForUpdate()->firstOrFail();
                $owned=DB::table('offers')->where('store_id',$u->store_id)->whereIn('variant_id',DB::table('variants')->where('product_id',$product->id)->whereNull('merged_into_id')->select('id'))->lockForUpdate()->get()->keyBy('id');
                abort_unless($owned->isNotEmpty(),403);
                foreach($rows as $row){
                    abort_unless(is_array($row)&&isset($row['id'])&&is_numeric($row['id']),422);
                    $old=$owned->get($row['id']);
                    abort_unless($old&&(int)($row['store_id']??0)===(int)$u->store_id,403);
                    $row['variant_id']=$old->variant_id; $row['purchase_type']=$old->purchase_type;
                    unset($row['affiliate'],$row['approved_affiliate_host'],$row['enabled']);
                    if($old->affiliate) unset($row['url']);
                    elseif(empty($row['url'])) $row['url']=null;
                    $this->offer(Request::create('/','POST',$row),$writer);
                }
                foreach($removed as $offerId){
                    abort_unless((is_int($offerId)||is_string($offerId))&&$owned->has($offerId),403);
                    DB::table('offers')->where('id',$offerId)->update(['enabled'=>false]);
                }
                $this->event('Saved vendor product prices',$product->id);
                return ['id'=>$product->id];
            });
        }
        $v = $r->validate(['id' => 'nullable|integer', 'name' => 'required|string|max:100', 'brand' => 'required|string|max:70', 'category_id' => 'required|integer|exists:categories,id',
            'description' => 'required|string|max:500', 'image' => ['nullable', 'regex:~^/images/[a-zA-Z0-9_-]+[.](webp|png|jpg)$~'],
            'photo' => 'nullable|image|mimes:jpeg,png,webp|max:5120', 'store_id' => 'nullable|integer',
            'label' => 'nullable|string|max:120', 'sku' => ['nullable', 'regex:/^[a-zA-Z0-9_-]{1,80}$/', 'unique:variants,sku'], 'feature' => 'nullable|string|max:120', 'confirm_distinct'=>'nullable|boolean']);

        $extra=$r->validate(['store_offers'=>'nullable|json','photos'=>'nullable|array|max:8','photos.*'=>'image|mimes:jpeg,png,webp|max:5120','keep_gallery'=>'nullable|json','primary_image'=>'nullable|string|max:255','meta_title'=>'nullable|string|max:70','meta_description'=>'nullable|string|max:160','seo_tags'=>'nullable|string|max:500','slug'=>'nullable|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/|max:120','publish_status'=>'nullable|in:draft,published,scheduled','publish_at'=>'nullable|required_if:publish_status,scheduled|date_format:Y-m-d\TH:i']);
        $v=array_merge($v,$extra);
        $oldProduct=empty($v['id'])?null:DB::table('products')->whereNull('merged_into_id')->where('id',$v['id'])->firstOrFail();
        if(!$admin && $oldProduct) abort_unless($oldProduct->store_id==$u->store_id && !$oldProduct->published,403,'Published or shared catalog details are managed by administrators.');
        if(!$admin){$v['store_id']=$u->store_id; $v['publish_status']='draft'; unset($v['publish_at']);}
        $existing=$oldProduct?array_values(array_unique(array_filter(array_merge([$oldProduct->image],json_decode($oldProduct->gallery??'[]',true)??[])))):[];
        $keep=array_key_exists('keep_gallery',$v)?json_decode($v['keep_gallery']??'[]',true):$existing;
        abort_unless(is_array($keep)&&array_is_list($keep)&&!array_diff($keep,$existing),422,'Invalid gallery selection.');
        $files=$r->file('photos',[]); if($r->hasFile('photo')) array_unshift($files,$r->file('photo'));
        abort_if(count($keep)+count($files)>8,422,'Maximum eight images.');
        abort_if(!$keep&&!$files&&empty($v['image']),422,'A product photo is required.');
        $directory = config('catalog.logo_directory', public_path('uploads'));
        $uploadedFiles=[];
        $rows=json_decode($r->input('store_offers','[]'),true);
        abort_unless(is_array($rows) && array_is_list($rows) && count($rows)<=500,422,'Invalid store offers.');
        $removed=json_decode($r->input('removed_offers','[]'),true);
        abort_unless(is_array($removed)&&array_is_list($removed)&&count($removed)<=500,422,'Invalid removed offers.');
        abort_if(!$oldProduct&&count($removed),422,'Invalid removed offers.');
        if(!$admin){foreach($rows as &$row){abort_unless(is_array($row) && (int)($row['store_id']??0)===(int)$u->store_id,403); unset($row['enabled'],$row['affiliate'],$row['approved_affiliate_host']);} unset($row);}
        if (empty($v['store_id'])) unset($v['store_id']);
        if (!empty($v['store_id'])) {
            abort_unless(DB::table('stores')->where('id', $v['store_id'])->exists(), 422, 'Invalid store.');
        }
        try {
        foreach ($files as $file) {
            $name = Str::uuid().'.'.$file->extension();
            $file->move($directory, $name);
            $uploadedFiles[] = '/uploads/'.$name;
            chmod($directory.'/'.$name, 0644);
        }
        $gallery=array_values(array_unique(array_merge($keep,$uploadedFiles,empty($v['image'])?[]:[$v['image']])));
        $primary=$v['primary_image']??null;
        if($primary==='new'||str_starts_with($primary??'', 'new:')) $primary=$uploadedFiles[(int)substr($primary,4)]??null;
        $v['image']=in_array($primary,$gallery,true)?$primary:($gallery[0]??null);
        $v['gallery']=json_encode($gallery);
        if(isset($v['publish_status'])){$v['published']=$v['publish_status']!=='draft';$v['publish_at']=$v['publish_status']==='scheduled'?\Carbon\Carbon::createFromFormat('Y-m-d\TH:i',$v['publish_at'],'Asia/Dhaka')->utc()->toDateTimeString():null;}
        return DB::transaction(function () use ($v,$rows,$removed,$writer,$admin,$u) {
            $brand=DB::table('brands')->where('name',$v['brand'])->first();
            abort_unless($brand && ($brand->active || (!empty($v['id']) && DB::table('products')->where('id',$v['id'])->where('brand',$v['brand'])->exists())),422,'Select an active brand.');
            $v['brand_id'] = $brand->id;
            $v['brand'] = $brand->name;
            $values = collect($v)->only(['name', 'description', 'brand', 'brand_id', 'category_id', 'image', 'store_id','gallery','meta_title','meta_description','seo_tags','published','publish_at'])->all() + ['updated_at' => now()];
            if (! empty($v['id'])) {
                $id = $v['id'];
                $locked=DB::table('products')->where('id', $id)->whereNull('merged_into_id')->lockForUpdate()->firstOrFail();
                if(!$admin) abort_unless($locked->store_id==$u->store_id && !$locked->published,403);
                DB::table('products')->where('id', $id)->update($values);
            } else {
                if($admin && empty($v['confirm_distinct'])) {
                    $candidates=DB::table('products')->where('brand',$v['brand'])->where('category_id',$v['category_id'])->whereNull('merged_into_id')->pluck('name');
                    foreach($candidates as $candidate) abort_if(\App\Catalog\ProductMatcher::score($candidate,$v['name'])>=60,422,'Possible duplicate: '.$candidate.'. Use the existing product or confirm a distinct model.');
                }
                $slug = $admin ? ($v['slug'] ?? Str::slug($v['name'])) : Str::limit(Str::slug($v['name']),85,'').'-'.Str::lower(Str::random(12));
                abort_if(! $slug || strlen($slug) > 120 || DB::table('products')->where('slug', $slug)->exists(), 422, 'Choose a unique product name.');
                $id = DB::table('products')->insertGetId($values + ['slug' => $slug, 'published' => true, 'created_at' => now()]);
            }
            if (! empty($v['sku'])) {
                abort_if(empty($v['label']) || DB::table('variants')->where('product_id', $id)->where('label', $v['label'])->exists(), 422, 'A new SKU needs a unique variant label.');
                DB::table('variants')->insert(['product_id' => $id, 'sku' => $v['sku'], 'label' => $v['label'], 'specs' => json_encode(['Feature' => $v['feature'] ?? $v['label'], 'Condition' => 'New'])]);
            }
            foreach($rows as $row) {
                abort_unless(is_array($row),422,'Invalid store offer.');
                if (empty($row['url'])) $row['url']=null;
                if (empty($row['approved_affiliate_host'])) $row['approved_affiliate_host']=null;
                $variant=DB::table('variants')->where('product_id',$id)->whereNull('merged_into_id');
                if (array_key_exists('variant_label',$row)) {
                    $label=$row['variant_label'];
                    abort_unless(is_string($label)&&mb_strlen(trim($label))<=120&&trim($label)!=='',422,'Select or type a variant.');
                    $label=trim(preg_replace('/\s+/u',' ',$label));
                    $normalize=fn($text)=>mb_strtolower(preg_replace('/\s+/u','',trim($text)));
                    $match=$variant->get()->first(fn($item)=>$normalize($item->label)===$normalize($label));
                    $row['variant_id']=$match?->id ?? DB::table('variants')->insertGetId(['product_id'=>$id,'sku'=>'AUTO-'.Str::uuid(),'label'=>$label,'specs'=>json_encode(['Feature'=>$v['feature']??$label,'Condition'=>'New'])]);
                } else {
                    if(empty($v['id'])||($row['variant_id']??null)==='new') $variant->where('sku',$v['sku']??'');
                    else $variant->where('id',$row['variant_id']??0);
                    $row['variant_id']=$variant->value('id');
                }
                abort_unless($row['variant_id'],422,'Select a valid product variant.');
                if(empty($v['id'])) unset($row['id']);
                if (!empty($row['id'])) {
                    $oldOffer=DB::table('offers')->where('id',$row['id'])->where('store_id',$row['store_id']??0)->whereIn('variant_id',DB::table('variants')->where('product_id',$id)->select('id'))->lockForUpdate()->first();
                    abort_unless($oldOffer,422,'Invalid existing store offer.');
                    if ((int)$oldOffer->variant_id !== (int)$row['variant_id']) {
                        abort_if(DB::table('offers')->where('store_id',$oldOffer->store_id)->where('variant_id',$row['variant_id'])->exists(),422,'This store already has the selected variant. Edit that offer instead.');
                        DB::table('offers')->where('id',$oldOffer->id)->update(['enabled'=>false]);
                        unset($row['id']);
                    }
                }
                $saved=$this->offer(Request::create('/','POST',$row),$writer);
                if(isset($row['enabled'])) DB::table('offers')->where('id',$saved['id'])->update(['enabled'=>(bool)$row['enabled']]);
            }
            abort_unless(DB::table('variants')->where('product_id',$id)->whereNull('merged_into_id')->exists(),422,'Add at least one store row with a variant.');
            foreach($removed as $offerId) {
                abort_unless(is_int($offerId)||ctype_digit((string)$offerId),422,'Invalid offer ID.');
                $offer=DB::table('offers')->where('id',$offerId)->whereIn('variant_id',DB::table('variants')->where('product_id',$id)->select('id'))->first();
                abort_unless($offer && ($admin || $offer->store_id==$u->store_id),422,'Offer does not belong to this product.');
                DB::table('offers')->where('id',$offerId)->update(['enabled'=>false]);
            }
            $this->event('Saved product', $id);

            return compact('id');
        });
        } catch (\Throwable $e) {
            foreach($uploadedFiles as $uploaded) @unlink($directory.'/'.basename($uploaded));
            throw $e;
        }
    }
}
