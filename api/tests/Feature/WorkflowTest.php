<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;
    private User $buyer, $vendor, $admin;
    private array $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->buyer = $this->member('customer');
        $this->vendor = $this->member('vendor',1);
        $this->admin = $this->member('admin');
        config(['commerce.commission_bps'=>1000]);
        foreach ([1,2] as $id) {
            DB::table('offers')->where('id',$id)->update(['store_id'=>$id,'price_minor'=>10000,
                'delivery_minor'=>500,'purchase_type'=>'vendor','quantity'=>1,'url'=>null,'affiliate'=>false]);
        }
        $this->cart = ['recipient'=>'QA','phone'=>'01700000000','address'=>'Demo street',
            'request_key'=>(string)Str::uuid(),'items'=>[['offer_id'=>1,'quantity'=>1]]];
    }

    private function member($role,$store=null): User
    {
        return User::factory()->create(['role'=>$role,'store_id'=>$store,'demo'=>true]);
    }

    private function sendAs(User $u,string $path,array $body)
    {
        return $this->actingAs($u)->postJson('/panel-api/'.$path,$body);
    }

    private function deliver(): int
    {
        $id=$this->sendAs($this->buyer,'checkout',$this->cart)->assertOk()->json('orders.0');
        $courier=DB::table('couriers')->insertGetId(['demo'=>true,'name'=>'Demo Ship']);
        foreach (['confirmed','shipped','delivered'] as $status) {
            $this->sendAs($this->vendor,'order-status',compact('id','status')+
                ['courier_id'=>$courier,'tracking_number'=>'Q123'])->assertOk();
        }
        $this->assertDatabaseHas('orders',['id'=>$id,'payment_status'=>'collected']);
        $this->assertSame(9500,(int)DB::table('vendor_ledger')->sum('amount_minor'));
        return $id;
    }

    public function test_checkout_retry_and_conflicting_reuse(): void
    {
        $ids=$this->sendAs($this->buyer,'checkout',$this->cart)->assertOk()->json('orders');
        $this->sendAs($this->buyer,'checkout',$this->cart)->assertJsonPath('orders',$ids);
        $this->sendAs($this->member('customer'),'checkout',$this->cart)->assertUnprocessable();
        $this->cart['items'][0]['offer_id']=2;
        $this->sendAs($this->buyer,'checkout',$this->cart)->assertStatus(409);
        $this->assertDatabaseCount('orders',1);
    }

    public function test_price_changed_or_invalid_second_line_rolls_back_the_cart(): void
    {
        $this->cart['items'][]=['offer_id'=>3,'quantity'=>1];
        $this->sendAs($this->buyer,'checkout',$this->cart)->assertUnprocessable();
        $this->assertDatabaseCount('orders',0);
        $this->assertDatabaseHas('offers',['id'=>1,'quantity'=>1]);
        array_pop($this->cart['items']);
        $this->cart['items'][0]['price_minor']=9000;
        $this->sendAs($this->buyer,'checkout',$this->cart)->assertStatus(409);
        $this->assertDatabaseCount('orders',0);
    }

    public function test_split_payment_must_reconcile_before_verification(): void
    {
        $this->sendAs($this->admin,'payment-methods',['cod'=>true,'bkash'=>true,'nagad'=>false,'bkash_number'=>'01700000000'])->assertOk();
        $this->cart['items'][]=['offer_id'=>2,'quantity'=>1];
        $this->cart+=['payment_method'=>'bkash','payment_reference'=>'abc123'];
        $this->sendAs($this->buyer,'checkout',$this->cart)->assertOk()->assertJsonCount(2,'orders');
        $p=DB::table('manual_payments')->first();
        $this->assertEquals(21000,$p->amount_minor);
        $this->assertEquals($p->amount_minor,DB::table('orders')->sum('total_minor'));
        $review=['id'=>$p->id,'status'=>'verified'];
        DB::table('manual_payments')->update(['amount_minor'=>1]);
        $this->sendAs($this->admin,'payment-review',$review)->assertStatus(409);
        DB::table('manual_payments')->update(['amount_minor'=>21000]);
        $this->sendAs($this->admin,'payment-review',$review)->assertOk();
        $this->assertEquals(2,DB::table('orders')->where('payment_status','verified')->count());
    }

    public function test_order_isolation_refund_cap_restock_and_payout_recheck(): void
    {
        $id=$this->deliver();
        $other=$this->member('vendor',2);
        $this->actingAs($other)->getJson('/panel-api/orders')->assertJsonCount(0,'orders');
        $this->sendAs($other,'order-status',['id'=>$id,'status'=>'confirmed'])->assertNotFound();
        $this->sendAs($this->vendor,'finance/withdraw',['request_key'=>'hold','amount_minor'=>9500])->assertOk();
        $this->sendAs($this->buyer,'returns',['id'=>$id,'action'=>'request','reason'=>'Damaged'])->assertOk();
        $this->sendAs($this->vendor,'returns',['id'=>$id,'action'=>'accept'])->assertOk();
        $approve=['id'=>$id,'action'=>'approve'];
        $this->sendAs($this->admin,'returns',$approve+['refund_minor'=>10501])->assertUnprocessable();
        $this->sendAs($this->admin,'returns',$approve+['refund_minor'=>5250])->assertOk();
        $complete=['id'=>$id,'action'=>'complete','refund_reference'=>'RF1','restock'=>true];
        $this->sendAs($this->admin,'returns',$complete)->assertOk();
        $this->sendAs($this->admin,'returns',$complete)->assertUnprocessable();
        $this->assertDatabaseHas('offers',['id'=>1,'quantity'=>1]);
        $this->assertSame(4750,(int)DB::table('vendor_ledger')->sum('amount_minor'));
        $this->assertDatabaseHas('order_status_events',['order_id'=>$id,'status'=>'return_complete']);
        $this->sendAs($this->admin,'finance/review',['id'=>1,'action'=>'approve','note'=>'Recheck'])->assertUnprocessable();
    }

    public function test_separate_payout_actors_and_duplicate_reference(): void
    {
        $this->deliver();
        $second=$this->member('admin');
        foreach (['a','b'] as $key) {
            $body=['request_key'=>$key,'amount_minor'=>4000];
            $id=$this->sendAs($this->vendor,'finance/withdraw',$body)->assertOk()->json('id');
            $this->sendAs($this->vendor,'finance/withdraw',$body)->assertJsonPath('id',$id);
            $this->sendAs($this->admin,'finance/review',['id'=>$id,'action'=>'approve','note'=>'Checked'])->assertOk();
            $paid=['id'=>$id,'action'=>'paid','payment_reference'=>'DEMO-PAYOUT','note'=>'Demo statement'];
            $this->sendAs($this->admin,'finance/review',$paid)->assertForbidden();
            $this->sendAs($second,'finance/review',$paid)->assertStatus($key==='a'?200:409);
        }
        $this->sendAs($this->vendor,'finance/withdraw',['request_key'=>'over','amount_minor'=>1501])->assertUnprocessable();
        $this->assertDatabaseCount('vendor_withdrawal_events',3);
    }

    public function test_alert_crossing_retries_and_unsubscribe(): void
    {
        $watch=['sku'=>'APPLE-IPHONE-13-PRO-1','target_minor'=>11000];
        $this->sendAs($this->buyer,'watch',$watch)->assertOk();
        $this->artisan('alerts:evaluate')->assertExitCode(0);
        $this->sendAs($this->buyer,'watch',$watch)->assertOk();
        $this->artisan('alerts:evaluate')->assertExitCode(0);
        $this->assertDatabaseCount('price_notifications',1);
        $this->sendAs($this->buyer,'alert',['id'=>DB::table('watchlist')->value('id'),'action'=>'delete'])->assertOk();
        $this->artisan('alerts:evaluate')->assertExitCode(0);
        $this->assertDatabaseCount('price_notifications',1);
    }

    public function test_live_admin_must_enrol_before_dashboard_access(): void
    {
        config(['catalog.demo'=>false]);
        $this->admin->demo=false;
        $this->admin->save();
        $this->actingAs($this->admin)->getJson('/panel-api/session')->assertJsonPath('requires_mfa',true);
        $this->getJson('/panel-api/dashboard')->assertForbidden();
        $this->postJson('/panel-api/finance',['basis_points'=>123])->assertForbidden();
    }

    public function test_publisher_click_callback_snapshot_and_reversal(): void
    {
        $secret=Str::random(48);
        config(['affiliate.keys'=>['pixel-mart'=>$secret],'affiliate.publisher_rate_bps'=>7000]);
        DB::table('offers')->where('id',1)->update(['purchase_type'=>'external','affiliate'=>true,
            'url'=>'https://www.daraz.com.bd/item?sub=COSTBD_CLICK_TOKEN','approved_affiliate_host'=>'www.daraz.com.bd']);
        $this->sendAs($this->buyer,'publisher-apply',[])->assertOk();
        $id=DB::table('affiliate_publishers')->value('id');
        $this->sendAs($this->admin,'publisher-review',['id'=>$id,'state'=>'approved'])->assertOk();
        $code=$this->sendAs($this->buyer,'publisher-link',['offer_id'=>1])->assertOk()->json('link.code');
        $redirect=$this->get('/api/v1/publisher-go/'.$code);
        $token=DB::table('outbound_clicks')->value('event_id');
        $redirect->assertRedirect('https://www.daraz.com.bd/item?sub='.$token);
        $payload=['click_token'=>$token,'order_minor'=>10000,'commission_minor'=>777,'external_ref'=>'QA-100'];
        $path='/api/v1/affiliate/callback/pixel-mart';
        $this->postJson($path,$payload)->assertUnauthorized();
        $sign=function($body) use($secret){
            $time=(string)time();
            return ['X-CostBD-Timestamp'=>$time,'X-CostBD-Signature'=>hash_hmac('sha256',$time.'.pixel-mart.'.json_encode($body),$secret)];
        };
        $this->postJson($path.'?note=test',$payload,$sign($payload))->assertUnprocessable();
        $conversion=$this->postJson($path,$payload,$sign($payload))->assertOk()->json('id');
        config(['affiliate.publisher_rate_bps'=>1000]);
        $this->postJson($path,$payload,$sign($payload))->assertJsonPath('id',$conversion);
        $this->assertDatabaseCount('affiliate_conversions',1);
        $this->assertDatabaseHas('affiliate_conversions',['publisher_rate_bps'=>7000,'publisher_minor'=>543]);
        foreach(['approved','approved','reversed','reversed'] as $state) {
            $this->sendAs($this->admin,'affiliate-review',['id'=>$conversion,'state'=>$state])->assertOk();
        }
        $this->assertDatabaseCount('affiliate_postings',2);
        foreach(['receivable_minor','revenue_minor','publisher_minor'] as $field)
            $this->assertEquals(0,DB::table('affiliate_postings')->sum($field));
        $this->sendAs($this->admin,'publisher-review',['id'=>$id,'state'=>'suspended'])->assertOk();
        $this->get('/api/v1/publisher-go/'.$code)->assertNotFound();
    }

    public function test_refund_rounding_preserves_whole_paisa(): void
    {
        $this->assertSame(29,\App\Services\VendorFinance::commissionReversal(100,10000,2900));
        $this->assertSame(3000000000000,\App\Services\VendorFinance::commissionReversal(9000000000000,9900000000000,3300000000000));
    }

    public function test_brand_filter_intersects_search_and_category(): void
    {
        $this->getJson('/api/v1/products?brand=Apple&q=iphone&category=phones')->assertJsonPath('total',2);
        $this->getJson('/api/v1/products?brand=Dell&q=iphone')->assertJsonPath('total',0);
    }

    public function test_order_search_paging_and_visibility(): void
    {
        $id = $this->deliver();
        $this->actingAs($this->buyer)->getJson('/panel-api/orders?q=Q123&order_status=delivered')
            ->assertOk()->assertJsonPath('orders.0.id', $id)->assertJsonCount(3, 'orders.0.timeline');
        $this->actingAs($this->member('customer'))->getJson('/panel-api/orders?q=Q123')
            ->assertOk()->assertJsonPath('total', 0);
        $this->actingAs($this->member('vendor',2))->getJson('/panel-api/orders?q=QA')
            ->assertOk()->assertJsonPath('total', 0);
        $order = (array) DB::table('orders')->find($id);
        unset($order['id']);
        for ($i=0; $i<26; $i++) {
            $order['request_key'] = (string) Str::uuid();
            $order['recipient'] = 'Page demo';
            DB::table('orders')->insert($order);
        }
        $this->actingAs($this->admin)->getJson('/panel-api/orders?q=Page&page=2&per_page=25')
            ->assertOk()->assertJsonPath('total', 26)->assertJsonCount(1, 'orders');
        $this->getJson('/panel-api/orders?q=Page&per_page=50')->assertOk()->assertJsonCount(26, 'orders');
        $this->getJson('/panel-api/orders?q=Page&order_status=pending')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/panel-api/orders?per_page=50000')->assertUnprocessable();
    }

    public function test_vendor_matching_search_and_private_history(): void
    {
        $path = '/panel-api/vendor-matches';
        $this->actingAs($this->buyer)->getJson($path)->assertForbidden();
        $this->actingAs($this->vendor)->getJson($path.'?q=iPhone')->assertOk()
            ->assertJsonPath('variants.0.name','Apple iPhone 13 Pro');
        $row=DB::table('variants')->find(1);
        $this->postJson('/panel-api/match-request',['name'=>'iPhone 13 Pro','brand'=>'Apple','label'=>$row->label])->assertOk();
        $id=$this->getJson($path.'?tab=pending')->assertJsonPath('total',1)->json('requests.0.id');
        $this->actingAs($this->member('vendor',2))->getJson($path)->assertJsonCount(0,'requests');
        $this->sendAs($this->admin,'review-match',['id'=>$id,'variant_id'=>1,'status'=>'approved'])->assertOk();
        $this->actingAs($this->vendor)->getJson($path.'?tab=approved')->assertJsonPath('requests.0.variant.id',1);
        DB::table('products')->where('id',$row->product_id)->update(['published'=>false]);
        $this->getJson($path.'?q=iPhone')->assertJsonCount(0,'variants');
        $this->getJson($path)->assertJsonPath('requests.0.variant',null);
    }
}
