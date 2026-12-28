<?php

namespace App\Http\Controllers;

use App\Catalog\PriceBdResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

final class UrlResolveController extends Controller
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'X-Robots-Tag' => 'noindex, nofollow',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
    ];

    // PanelAccess normally checks only panel-api/* paths. Apply the same
    // active-account, session-version and admin MFA checks here.
    private function access(Request $request): string
    {
        $user = $request->user();
        if (! $user) {
            return 'guest';
        }
        if (! $user->active || (int) $user->session_version !== (int) $request->session()->get('panel_version', -1)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return 'guest';
        }

        return $user->role === 'admin' && $user->otp_secret ? 'admin' : 'denied';
    }

    public function index(Request $request, PriceBdResolver $resolver): Response
    {
        $access = $this->access($request);
        $count = $access === 'admin' ? $resolver->candidates()->count() : 0;
        $nonce = base64_encode(random_bytes(18));

        return response()->view('url-resolve', compact('access', 'count', 'nonce'),
            $access === 'denied' ? 403 : 200, self::HEADERS + [
                'Content-Security-Policy' => "default-src 'none'; connect-src 'self'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'",
            ]);
    }

    // One offer per POST keeps the page usable on shared hosting without a worker.
    public function step(Request $request, PriceBdResolver $resolver): JsonResponse
    {
        $access = $this->access($request);
        abort_if($access === 'guest', 401, 'Session expired. Reload and sign in again.');
        abort_unless($access === 'admin', 403);
        $input = $request->validate([
            'mode' => ['required', 'in:preview,apply'],
            'after' => ['required', 'integer', 'min:0'],
            'confirm' => ['required_if:mode,apply', 'accepted_if:mode,apply'],
        ]);
        $apply = $input['mode'] === 'apply';
        $row = $resolver->candidates((int) $input['after'])->orderBy('id')->first();
        if (! $row) {
            return response()->json(['status' => 'done'], 200, self::HEADERS);
        }

        $lock = Cache::lock('costbd:pricebd:web', 45);
        if (! $lock->get()) {
            return response()->json(['message' => 'Another lookup is running. Try again shortly.'], 409, self::HEADERS);
        }
        try {
            $result = $resolver->resolveOffer($row->id, $apply, $request->user()->id);

            return response()->json(['id' => $row->id] + $result, 200, self::HEADERS);
        } finally {
            $lock->release();
        }
    }
}
