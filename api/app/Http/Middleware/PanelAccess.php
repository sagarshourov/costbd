<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class PanelAccess
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->is('panel-api/*')) return $next($request);
        $path = substr($request->path(),10);
        $u = $request->user();
        if ($u && (!$u->active
            || (int)$u->session_version !== (int)$request->session()->get('panel_version',0))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $u = null;
            abort_unless($path === 'session',401);
        }
        if (!in_array($path,['google-start','google-finish','session','login','login-verify','register','logout'],true)) {
            abort_unless($u,401);
            abort_if($u->role==='admin' && !$u->otp_secret && $path!=='security',
                403,'Set up two-factor authentication to continue.');
            $roles = match ($path) {
                'security','dashboard','profile','orders','returns' => ['admin','vendor','customer'],
                'watch','checkout','alerts','alert','publisher','publisher-apply','publisher-link' => ['customer'],
                'finance/withdraw','vendor-matches','match-request' => ['vendor'],
                'store-page' => ['vendor'],
                'csv-sections','csv-download','csv-import' => ['admin','vendor'],
                'csv-match','footer-settings','homepage','homepage-search','admin-summary','admin-products','admin-records','product-search','merge-product','bulk-products','bulk-merge-products','auto-merge-product','review-match' => ['admin'],
                'offer' => ['admin','vendor'],
                'archive-vendor-product' => ['vendor'],
                'product' => ['admin','vendor'],
                'order-status' => ['admin','vendor'],
                'finance','couriers' => $request->isMethod('GET') ? ['admin','vendor'] : ['admin'],
                'payment-methods' => $request->isMethod('GET') ? ['customer','vendor','admin'] : ['admin'],
                'category','brand','store','vendor','moderate','promotions','deal','coupon',
                'payments','payment-review','finance/review','affiliate','affiliate-report','affiliate-review',
                'publishers','publisher-review' => ['admin'],
                default => [],
            };
            abort_unless(in_array($u->role,$roles,true),403,'Access denied for this action.');
        }
        $response = $next($request);
        if ($u?->role === 'admin' && $request->isMethod('POST') && $response->isSuccessful()
            && !in_array($path,['security','logout','login','login-verify','register','moderate','offer','brand','product','category','store','vendor'],true)) {
            $id = $request->input('id');
            DB::table('panel_events')->insert(['user_id'=>$u->id,'action'=>'admin.'.$path,
                'record_id'=>is_numeric($id)?max(0,(int)$id):0,'created_at'=>now()]);
        }
        // Streamed CSV responses use Symfony's header bag, not Laravel's header() helper.
        $response->headers->set('Cache-Control','private, no-store');
        return $response;
    }
}
