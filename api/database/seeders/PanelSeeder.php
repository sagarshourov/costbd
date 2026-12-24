<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class PanelSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('catalog.demo') || ! app()->environment('local', 'testing')) {
            return;
        }
        foreach (['admin' => 'Demo Admin', 'vendor' => 'Pixel Mart', 'customer' => 'Demo Customer'] as $role => $name) {
            $pass = env('DEMO_'.strtoupper($role).'_PASSWORD');
            if (! $pass || strlen($pass) < 12) {
                continue;
            }
            $email = $role.'@costbd.test';
            if (User::where('email', $email)->exists()) {
                continue;
            }
            $user = new User(['email' => $email, 'name' => $name, 'password' => $pass]);
            $user->role = $role;
            $user->demo = true;
            if ($role === 'vendor') {
                $user->store_id = DB::table('stores')->where('demo', true)->where('slug', 'pixel-mart')->firstOrFail()->id;
            }
            $user->save();
            if ($role === 'customer') {
                foreach (DB::table('variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.demo', true)->whereIn('v.sku', ['APPLE-IPHONE-13-PRO-1', 'APPLE-AIRPODS-MAX-1', 'DELL-XPS-13-9300-1'])->pluck('v.id') as $id) {
                    DB::table('watchlist')->insert(['user_id' => $user->id, 'variant_id' => $id, 'target_minor' => 6500000, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }
}
