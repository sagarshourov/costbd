<?php

namespace App\Http\Controllers;

use App\Catalog\CatalogCsv;
use App\Catalog\CsvIdentity;
use Illuminate\Support\Facades\Schema;
use App\Catalog\CatalogReferences;
use App\Catalog\PriceWriter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class CsvController extends Controller
{
    private const SECTIONS = [
        'products' => ['products', 'id,name,brand,category_id,description,image,store_id,slug', true],
        'variants' => ['variants', 'id,product_id,sku,label,specs', true],
        'prices' => ['offers', 'id,variant_id,store_id,price_minor,delivery_minor,original_minor,in_stock,url,purchase_type,quantity,affiliate,approved_affiliate_host', true],
        'categories' => ['categories', 'id,name,image,parent_id,sort_order', true],
        'brands' => ['brands', 'id,name,active', true],
        'stores' => ['stores', 'id,name,host,active', true],
        'vendors' => ['users', 'id,name,email,store_id,active,phone,business_address', false],
        'customers' => ['users', 'id,name,email,active,phone,business_address', false],
        'coupons' => ['coupons', 'id,store_id,code,terms,starts_at,ends_at,active', true],
        'orders' => ['orders', 'id,store_id,offer_id,product_name,quantity,price_minor,delivery_minor,total_minor,commission_minor,status,payment_status,created_at', false],
        'ledger' => ['vendor_ledger', 'id,store_id,order_id,kind,amount_minor,created_at', false],
        'withdrawals' => ['vendor_withdrawals', 'id,store_id,user_id,amount_minor,status,created_at', false],
        'matches' => ['product_match_requests', 'id,store_id,user_id,name,brand,label,status,variant_id,note,created_at', false],
        'events' => ['panel_events', 'id,user_id,action,record_id,created_at', false],
    ];

    private function allowed(Request $r): array
    {
        $u = $r->user();
        abort_unless($u && in_array($u->role, ['admin', 'vendor'], true), 403);
        if ($u->role === 'vendor') {
            abort_unless($u->store_id && DB::table('stores')->where('id', $u->store_id)->where('active', true)->exists(), 403);
        }
        $out = [];
        if ($u->role === 'admin') {
            $out['catalog'] = ['fields' => explode(',', CatalogCsv::FIELDS), 'import' => true];
        }
        foreach (self::SECTIONS as $key => $s) {
            if ($u->role === 'vendor' && in_array($key, ['vendors', 'customers', 'events'], true)) {
                continue;
            }
            $out[$key] = ['fields' => explode(',', $s[1]), 'import' => $s[2] && ($u->role === 'admin' || in_array($key, ['products', 'variants', 'prices'], true))];
        }

        return $out;
    }

    private function query(Request $r, string $key)
    {
        $u = $r->user();
        $vendor = $u->role === 'vendor';
        $table = self::SECTIONS[$key][0];
        $q = DB::table($table);
        $stores = DB::table('stores')->when($vendor, fn ($q) => $q->where('id', $u->store_id));
        $products = DB::table('products')->whereNull('merged_into_id')->when($vendor, fn ($q) => $q->where('store_id', $u->store_id));
        if ($key === 'products') {
            return $products;
        }
        if ($key === 'variants') {
            return $q->whereNull('merged_into_id')->whereIn('product_id', $products->select('id'));
        }
        if ($key === 'stores') {
            return $stores;
        }
        if ($key === 'brands') {
            return $q;
        }
        if (in_array($key, ['vendors', 'customers'], true)) {
            return $q->where('role', $key === 'vendors' ? 'vendor' : 'customer');
        }
        if ($key === 'events') {
            return $q->whereIn('user_id', DB::table('users')->select('id'));
        }
        if ($key !== 'categories') {
            $q->whereIn('store_id', $stores->select('id'));
        }
        if ($key === 'prices') {
            $q->whereIn('variant_id', DB::table('variants')->whereNull('merged_into_id')->whereIn('product_id', DB::table('products')->whereNull('merged_into_id')->select('id'))->select('id'));
        }

        return $q;
    }

    public function index(Request $r)
    {
        return ['sections' => $this->allowed($r)];
    }

    public function matches(Request $r)
    {
        abort_unless($r->user()?->role === 'admin', 403);
        $rules = [];
        foreach (CatalogReferences::TYPES as $type) {
            $rules[$type] = 'required|array|max:3000';
            $rules[$type.'.*'] = 'required|string|max:800';
        }

        return (new CatalogReferences)->review($r->validate($rules));
    }

    public function download(Request $r)
    {
        $key = $r->query('section');
        $allowed = $this->allowed($r);
        abort_unless(isset($allowed[$key]), 403);
        $fields = $allowed[$key]['fields'];
        $template = $r->boolean('template');
        abort_if($key === 'catalog' && ! $template, 422, 'Catalog is an import-only format.');

        return response()->streamDownload(function () use ($r, $key, $fields, $template) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, $fields, ',', '"', '');
            if (! $template) {
                foreach ($this->query($r, $key)->select($fields)->lazyById(500) as $row) {
                    $values = [];
                    foreach ($fields as $field) {
                        $v = (string) ($row->$field ?? '');
                        if (preg_match('/^[\s]*[=+@-]/u', $v) && ! is_numeric($v)) {
                            $v = "'".$v;
                        }
                        $values[] = $v;
                    }
                    fputcsv($f, $values, ',', '"', '');
                }
            }
            fclose($f);
        }, $key.($template ? '-template' : '').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function upload(Request $r, PortalController $portal, PromotionController $promotion, PriceWriter $writer)
    {
        $allowed = $this->allowed($r);
        $max = $r->input('section') === 'catalog' ? 60 : 25;
        $v = $r->validate(['section' => 'required|string', 'rows' => 'required|array|list|min:1|max:'.$max, 'rows.*' => 'array', 'preview' => 'required|boolean']);
        $key = $v['section'];
        abort_unless($allowed[$key]['import'] ?? false, 403);
        $results = [];
        if ($key === 'catalog') {
            $migration='2026_12_27_000290_csv_import_keys';
            $hasKeys=Schema::hasTable('csv_import_keys');
            $ready=$hasKeys && Schema::hasColumns('csv_import_keys',['source_key','product_id','variant_id'])
                && DB::table('migrations')->where('migration',$migration)->exists();
            $notice='Clean URL setup is incomplete. Check migration status for '.$migration.' and run the pending migration before importing. Then validate again.';
            if ($hasKeys && !$ready) abort(422,$notice);
            if (!$ready && !$v['preview']) abort(422,$notice);
            if (!class_exists(CsvIdentity::class)) abort(422,'Upload app/Catalog/CsvIdentity.php and refresh Composer autoload before validating.');
            $catalog = new CatalogCsv(new CatalogReferences, $writer, $hasKeys);

            // Keep the batch atomic. Never report a rolled-back write as a successful row.
            try {
                $results=DB::transaction(function () use ($catalog, $v) {
                    $results = [];
                    foreach ($v['rows'] as $i => $row) {
                        try {
                            $results[] = ['row' => $i, 'ok' => true] + $catalog->process($row, (bool) $v['preview']);
                        } catch (ValidationException|HttpExceptionInterface $e) {
                            $results[] = ['row' => $i, 'ok' => false, 'message' => $e instanceof ValidationException
                                ? collect($e->errors())->flatten()->first() : $e->getMessage()];
                        } catch (UniqueConstraintViolationException $e) {
                            $results[] = ['row' => $i, 'ok' => false, 'message' => 'Duplicate variant or store offer. Review the existing listing.'];
                        }
                    }
                    return $results;
                }, 3);
            } catch (\Throwable $e) {
                report($e);
                abort(422,'Catalog batch rolled back. Check the Laravel error log for this request before retrying.');
            }
            return ['results'=>$results,'import_ready'=>$ready,'setup_message'=>$ready ? null : $notice];
        }
        foreach ($v['rows'] as $i => $row) {
            try {
                DB::beginTransaction();
                $row = array_intersect_key($row, array_flip($allowed[$key]['fields']));
                foreach ($row as $k => $value) {
                    abort_unless(is_string($value) || is_numeric($value) || is_null($value), 422, 'Invalid cell');
                    if ($value === '') {
                        $row[$k] = null;
                    }
                }
                if (! empty($row['id'])) {
                    abort_unless($this->query($r, $key)->where('id', $row['id'])->exists(), 404, 'Record not found or not owned.');
                } else {
                    unset($row['id']);
                }
                if ($key === 'products' && ! empty($row['id'])) {
                    $old = $this->query($r, $key)->where('id', $row['id'])->first();
                    if (($row['image'] ?? null) === $old->image) {
                        unset($row['image']);
                    }
                }
                if ($key === 'prices' && $r->user()->role === 'vendor') {
                    unset($row['affiliate'],$row['approved_affiliate_host']);
                }
                $child = Request::create('/', 'POST', $row);
                $child->setUserResolver(fn () => $r->user());
                switch ($key) {
                    case 'products':
                        if (empty($row['id'])) {
                            $child->merge(['publish_status' => 'draft']);
                        }
                        $portal->product($child, $writer);
                        break;
                    case 'prices':
                        $portal->offer($child, $writer);
                        break;
                    case 'brands':
                        $portal->brand($child);
                        break;
                    case 'stores':
                        $portal->store($child);
                        break;
                    case 'coupons':
                        $promotion->coupon($child);
                        break;
                    case 'categories':
                        $portal->category($child);
                        break;
                    case 'variants':
                        $data = Validator::make($row, ['id' => 'nullable|integer', 'product_id' => 'required|integer', 'sku' => 'required|regex:/^[a-zA-Z0-9_-]{1,80}$/', 'label' => 'required|string|max:120', 'specs' => 'required|json'])->validate();
                        $p = $this->query($r, 'products')->where('id', $data['product_id'])->lockForUpdate()->first();
                        abort_unless($p, 404);
                        abort_if($r->user()->role === 'vendor' && $p->published, 403);
                        $id = $data['id'] ?? null;
                        unset($data['id']);
                        if ($id) {
                            $old = $this->query($r, 'variants')->where('id', $id)->first();
                            abort_unless($old && $old->product_id == $p->id && $old->sku === $data['sku'], 422, 'Cannot move variant or change SKU.');
                            DB::table('variants')->where('id', $id)->update($data);
                        } else {
                            DB::table('variants')->insert($data);
                        }
                        break;
                }
                if ($v['preview']) {
                    DB::rollBack();
                } else {
                    DB::commit();
                }
                $results[] = ['row' => $i, 'ok' => true];
            } catch (\Throwable $e) {
                DB::rollBack();
                $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : ($e instanceof HttpExceptionInterface ? ($e->getMessage() ?: 'Record rejected') : 'Database or record validation failed');
                $results[] = ['row' => $i, 'ok' => false, 'message' => $message];
            }
        }

        return ['results' => $results];
    }
}
