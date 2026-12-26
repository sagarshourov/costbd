<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FooterSettings extends Controller
{
    private const NETWORKS = [
        'facebook'=>['facebook.com','www.facebook.com','m.facebook.com','fb.com'],
        'youtube'=>['youtube.com','www.youtube.com','m.youtube.com','youtu.be'],
        'instagram'=>['instagram.com','www.instagram.com'],
        'tiktok'=>['tiktok.com','www.tiktok.com','vm.tiktok.com','vt.tiktok.com'],
    ];

    public static function read(): ?array
    {
        $json=DB::table('homepage_settings')->where('id',2)->value('settings');
        if (!$json) return null;
        return array_replace(array_fill_keys(array_keys(self::NETWORKS),null),
            array_intersect_key(json_decode($json,true,512,JSON_THROW_ON_ERROR),self::NETWORKS));
    }

    public function manage(Request $request): array
    {
        abort_unless($request->user()?->role==='admin',403);
        if ($request->isMethod('post')) {
            $rules=array_fill_keys(array_keys(self::NETWORKS),'present|nullable|string|max:2048|url:https');
            $values=$request->validate($rules);
            foreach($values as $network=>$url){
                if(!$url) continue;
                $parts=parse_url($url);
                if (!in_array(strtolower($parts['host']??''),self::NETWORKS[$network],true)
                    || isset($parts['user']) || isset($parts['port']) || str_contains($url,chr(92))) {
                    throw ValidationException::withMessages([$network=>'Use an HTTPS link from '.self::NETWORKS[$network][0].'.']);
                }
            }
            DB::table('homepage_settings')->upsert([['id'=>2,'settings'=>json_encode($values,JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now()]],['id'],['settings','updated_at']);
        }
        return ['links'=>self::read()??array_fill_keys(array_keys(self::NETWORKS),null)];
    }
}
