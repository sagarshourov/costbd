<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
class VendorFinance {
 public static function rate(): int {return (int)(DB::table('commission_settings')->where('demo',config('catalog.demo'))->value('basis_points') ?? config('commerce.commission_bps'));}
 private static function entry($o,string $kind,int $amount): void {DB::table('vendor_ledger')->insertOrIgnore(['store_id'=>$o->store_id,'order_id'=>$o->id,'kind'=>$kind,'amount_minor'=>$amount,'created_at'=>now()]);}
 public static function sale($o): void {if($o->purchase_type!=='vendor')return;DB::table('stores')->where('id',$o->store_id)->lockForUpdate()->firstOrFail();self::entry($o,'sale',(int)$o->total_minor);self::entry($o,'commission',-(int)$o->commission_minor);}
 public static function refund($o,int $amount): void {if($o->purchase_type!=='vendor')return;self::sale($o);self::entry($o,'refund',-$amount);$reversal=self::commissionReversal((int)$o->commission_minor,(int)$o->total_minor,$amount);self::entry($o,'commission_reversal',$reversal);}
 public static function commissionReversal(int $commission,int $total,int $refund): int
 {
     if ($total<=0 || $refund<=0 || $commission<=0) return 0;
     if ($refund >= $total) return $commission;
     // Exact floor(commission * refund / total) without a potentially overflowing product.
     // Each step consumes one bit of commission. Cart bounds keep 3 * total within int64.
     $quotient=$remainder=0;
     foreach (str_split(decbin($commission)) as $bit) {
         $remainder=2*$remainder+($bit==='1'?$refund:0);
         $quotient=2*$quotient+intdiv($remainder,$total);
         $remainder%=$total;
     }
     return $quotient;
 }
}
