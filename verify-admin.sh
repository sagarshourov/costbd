#!/bin/sh
set -eu
cd "$(dirname "$0")"
docker compose exec -T api php -d memory_limit=256M -r '
require "vendor/autoload.php";
$app=require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!class_exists(App\Http\Controllers\AdminOverview::class)){fwrite(STDERR,"Old API container detected.\n");exit(1);}
$start=microtime(true);
$result=(new App\Http\Controllers\AdminOverview())->read((bool)config("catalog.demo"));
if($result["revision"]!=="compact-admin-1" || count($result["offers"])>6 || count($result["variants"])!==0) exit(1);
printf("API compact-admin-1 OK | %d products | %d recent prices | %.1f MiB peak | %.2f seconds\n",$result["counts"]["products"],count($result["offers"]),memory_get_peak_usage(true)/1048576,microtime(true)-$start);
'
docker compose exec -T web node --input-type=module <<'JS'
import {readdirSync,readFileSync} from 'node:fs'
const assets='dist/assets/'
if(!readdirSync(assets).some(file=>file.endsWith('.js')&&readFileSync(assets+file,'utf8').includes('admin-products'))) throw Error('Old web container detected')
for(const path of ['admin-summary','admin-products','admin-records']){
 const response=await fetch('http://127.0.0.1:8080/panel-api/'+path,{headers:{Accept:'application/json'}})
 if(response.status!==401)throw Error(path+' should return 401 for a signed-out visitor. Received '+response.status)
}
console.log('Web build and protected admin routes OK. Reload /admin.')
JS
