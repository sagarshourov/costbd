<?php

use App\Catalog\Registration;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('catalog:token {slug}', function () {
    $token = bin2hex(random_bytes(32));
    $changed = DB::table('stores')->where('slug', $this->argument('slug'))
        ->update(['token_hash' => hash('sha256', $token)]);
    if (! $changed) {
        $this->error('Unknown store');

        return 1;
    }
    $this->line($token);
})->purpose('Rotate the private collector token for a single store and display it once');

Artisan::command('catalog:register {file}', function () {
    $rows = json_decode(file_get_contents($this->argument('file')), true, 32, JSON_THROW_ON_ERROR);
    $added = app(Registration::class)->register($rows);
    $this->info("Registered $added new mappings. Send observations to publish prices.");
})->purpose('Register reviewed store and variant mappings from a private JSON file');

Artisan::command('panel:admin {email}', function () {
    $email = strtolower(trim($this->argument('email')));
    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || DB::table('users')->where('email', $email)->exists()) {
        $this->error('Use a new, valid email address.');

        return 1;
    }
    $password = $this->secret('Administrator password (12–72 bytes)');
    if (strlen((string) $password) < 12 || strlen($password) > 72 || $password !== $this->secret('Confirm password')) {
        $this->error('Password requirements not met or entries differ.');

        return 1;
    }
    $user = new User(['name' => 'Administrator', 'email' => $email, 'password' => $password]);
    $user->role = 'admin';
    $user->save();
    $this->info('Administrator created. Open /admin.');
})->purpose('Create a new administrator interactively for the current catalogue');

Artisan::command('alerts:evaluate', function(){
 DB::table('watchlist')->whereNotNull('target_minor')->where('alert_paused',false)->orderBy('id')->chunkById(100,function($rows){foreach($rows as $row){DB::transaction(function()use($row){$w=DB::table('watchlist')->where('id',$row->id)->lockForUpdate()->first();if(!$w||$w->alert_paused||!$w->target_minor)return;$u=DB::table('users')->where('id',$w->user_id)->first();if(!$u||!$u->active)return;$total=app(\App\Catalog\Catalog::class)->offers()->where('v.id',$w->variant_id)->whereNotNull('o.delivery_minor')->selectRaw('min(o.price_minor+o.delivery_minor) as total')->first()->total;$reached=$total!==null&&$total<=$w->target_minor;if($reached&&!$w->alert_reached)DB::table('price_notifications')->insert(['user_id'=>$w->user_id,'variant_id'=>$w->variant_id,'total_minor'=>$total,'created_at'=>now(),'updated_at'=>now()]);if($total!==null)DB::table('watchlist')->where('id',$w->id)->update(['alert_reached'=>$reached]);});}});
})->purpose('Evaluate active price targets and create in-app notifications');

Artisan::command('catalog:categories', function () {
    if (DB::table('categories')->exists()) {
        $this->info('Categories already exist. Nothing changed.');
        return 0;
    }
    $this->info(\App\Catalog\Categories::install().' categories created.');
})->purpose('Install the retail category tree in an empty catalog');

require __DIR__.'/daily_prices.php';
