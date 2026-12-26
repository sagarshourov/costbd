<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

trait GoogleCustomers
{
    private function googleEnabled(): bool
    {
        $uri = config('services.google.redirect');
        return filled(config('services.google.id')) && filled(config('services.google.secret'))
            && is_string($uri) && filter_var($uri, FILTER_VALIDATE_URL)
            && (str_starts_with($uri, 'https://') || preg_match('~^http://(localhost|127\.0\.0\.1)(:\d+)?/~', $uri));
    }

    public function googleStart(Request $r): array
    {
        abort_unless($this->googleEnabled(),503);
        $user = Auth::user();
        if ($user) {
            abort_unless($user->role === 'customer' && !$user->google_sub,403);
            $r->validate(['current_password'=>'required|string|max:128|current_password']);
        }
        $state = Str::random(64);
        $verifier = Str::random(80);
        $r->session()->forget('pending_login');
        $r->session()->put('google_flow', [
            'state'=>$state, 'verifier'=>$verifier, 'actor'=>$user?->id,
            'expires'=>time()+600,
        ]);
        return ['url'=>'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id'=>config('services.google.id'), 'redirect_uri'=>config('services.google.redirect'),
            'response_type'=>'code', 'scope'=>'openid email profile', 'prompt'=>'select_account',
            'state'=>$state, 'code_challenge_method'=>'S256',
            'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),
        ],'', '&', PHP_QUERY_RFC3986)];
    }

    public function googleFinish(Request $r): array
    {
        abort_unless($this->googleEnabled(),503);
        $v = $r->validate(['state'=>'required|string|max:128','code'=>'required|string|max:4096']);
        $flow = $r->session()->pull('google_flow');
        abort_unless($flow && $flow['expires'] > time() && $flow['actor'] === Auth::id()
            && hash_equals($flow['state'],$v['state']),422,'Google session expired. Please try again.');
        $failure = 'Google could not verify your account. Please try again.';
        try {
            $token = Http::asForm()->withoutRedirecting()->timeout(6)->post('https://oauth2.googleapis.com/token',[
                'client_id'=>config('services.google.id'), 'client_secret'=>config('services.google.secret'),
                'redirect_uri'=>config('services.google.redirect'), 'grant_type'=>'authorization_code',
                'code'=>$v['code'], 'code_verifier'=>$flow['verifier'],
            ]);
            abort_unless($token->ok() && filled($token->json('access_token')),422,$failure);
            $info = Http::withToken($token->json('access_token'))->withoutRedirecting()->timeout(6)
                ->get('https://openidconnect.googleapis.com/v1/userinfo');
        } catch (ConnectionException) {
            abort(502,'Could not reach Google. Try again later.');
        }
        $sub = $info->json('sub');
        $email = strtolower(trim((string)$info->json('email')));
        abort_unless($info->ok() && $info->json('email_verified') === true && is_string($sub)
            && filled($sub) && strlen($sub)<=255 && strlen($email)<=254 && filter_var($email,FILTER_VALIDATE_EMAIL),422,$failure);
        try {
            $user = DB::transaction(function () use ($sub,$email,$info,$flow) {
                $user = User::where('google_sub',$sub)->lockForUpdate()->first();
                if ($flow['actor']) {
                    $owner = User::lockForUpdate()->findOrFail($flow['actor']);
                    abort_unless(!$user && !$owner->google_sub && $owner->active && $owner->role==='customer'
                        && strtolower($owner->email)===$email && (int)$owner->session_version===(int)session('panel_version',0),
                        422,'Choose an unlinked Google account with your CostBD email.');
                    $owner->google_sub = $sub;
                    $owner->email_verified_at = now();
                    $owner->save();
                    $this->audit($owner,'Connected Google');
                    return $owner;
                }
                if (!$user) {
                    abort_if(User::where('email',$email)->exists(),422,
                        'This email is registered. Sign in with your password and connect Google from your customer profile.');
                    $user = new User(['name'=>mb_substr(trim((string)$info->json('name')) ?: 'Customer',0,80),
                        'email'=>$email,'password'=>Str::random(64)]);
                    $user->role = 'customer';
                    $user->google_sub = $sub;
                    $user->google_only = true;
                    $user->email_verified_at = now();
                    $user->save();
                    $this->audit($user,'Registered with Google');
                }
                abort_unless($user->active && $user->role==='customer' && hash_equals($user->google_sub,$sub),403,'Google sign-in unavailable for this account.');
                if (!$user->otp_secret) $this->audit($user,'Signed in with Google');
                return $user;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(422,'Account already registered. Try signing in again.');
        }
        if ($flow['actor']) {
            Auth::setUser($user);
            return $this->session();
        }
        $result = $this->challengeOrLogin($r,$user);
        if ($user->google_only && !$user->otp_secret) $r->session()->put('google_password_until',time()+600);
        return $result;
    }
}
