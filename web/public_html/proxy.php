<?php
// Fixed upstream; never accept an arbitrary destination from a client.
$base='https://api.costbd.com';
$path=parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method=$_SERVER['REQUEST_METHOD'];
$query=$_SERVER['QUERY_STRING'] ?? '';
function stop($status,$message){http_response_code($status);header('Content-Type: application/json');echo json_encode(['message'=>$message]);exit;}
// The only redirect inputs are an offer ID or an issued publisher code.
if (preg_match('~^/(?:go/|api/v1/(?:go|publisher-go)/)~D',$path)) {
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex, nofollow');
    if (!in_array($method,['GET','HEAD'],true)) stop(405,'Method not allowed');
    if (preg_match('~^/(?:api/v1/)?go/([1-9][0-9]{0,17})/?$~D',$path,$m)) {
        $endpoint='/api/v1/go/'.$m[1];
    } elseif (preg_match('~^/(?:go/p|api/v1/publisher-go)/([a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12})/?$~iD',$path,$m)) {
        $endpoint='/api/v1/publisher-go/'.$m[1];
    } else stop(404,'Offer unavailable');
    if (!function_exists('curl_init')) stop(503,'Store temporarily unavailable');
    $c=curl_init($base.$endpoint);
    $target=null;
    curl_setopt_array($c,[
        CURLOPT_NOBODY=>$method==='HEAD', CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>6, CURLOPT_TIMEOUT=>12,
        CURLOPT_HTTPHEADER=>['Accept: application/json'],
        CURLOPT_HEADERFUNCTION=>static function($c,$line)use(&$target){
            if(stripos($line,'Location:')===0)$target=trim(substr($line,9));
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION=>static fn($c,$chunk)=>strlen($chunk),
    ]);
    $ok=curl_exec($c);
    $code=curl_getinfo($c,CURLINFO_RESPONSE_CODE);
    if (!$ok || $code>=500) stop(503,'Store temporarily unavailable');
    if ($code===429) stop(429,'Try again later');
    if ($code!==302 || !$target || !str_starts_with($target,'https://') ||
        !filter_var($target,FILTER_VALIDATE_URL) || parse_url($target,PHP_URL_USER)!==null ||
        str_contains($target,chr(92))) stop(404,'Offer unavailable');
    header('Location: '.$target,true,302);
    exit;
}
if(!in_array($method,['GET','POST'],true)) stop(405,'Method not allowed');
$panel=preg_match('~^/panel-api/(?:[a-z]+(?:-[a-z]+)*|finance/(?:review|withdraw))$~D',$path);
$news=$path==='/newsletter' && $method==='POST';
if($news){$path='/api/v1/newsletter';if(!str_starts_with($_SERVER['CONTENT_TYPE']??'','application/json'))stop(415,'JSON required');}
if(!$news && $method==='POST' && (!$panel || empty($_SERVER['HTTP_X_CSRF_TOKEN']))) stop(419,'Missing session token');
if(preg_match('~^/uploads/([a-zA-Z0-9_-]+\.(?:png|jpe?g|webp|gif))$~Di',$path)){header('Location: '.$base.$path,true,302);exit;}
$saved=preg_match('~^/saved-data/([^/]+)$~D',$path,$m);
if($saved){$path='/api/v1/products';$query=http_build_query(['sku'=>rawurldecode($m[1]),'limit'=>1]);}
$public=preg_match('~^/api/v1/(?:home|menu|brands(?:/[a-z0-9-]+)?|products(?:/[a-z0-9-]+)?|stores/[a-z0-9-]+/page|coupons|sitemap)$~D',$path);
$special=in_array($path,['/robots.txt','/sitemap.xml'],true);
if(!$news && !$panel && !$public && !$special) stop(404,'Not found');
if(!function_exists('curl_init')) stop(503,'PHP cURL extension required');
function requestJson($url){$c=curl_init($url);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_HTTPHEADER=>['Accept: application/json']]);$raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);if($status!==200) stop(503,'Catalogue unavailable');return json_decode($raw,true,512,JSON_THROW_ON_ERROR);}
if($special){$menu=requestJson($base.'/api/v1/menu');$site='https://costbd.com';if($path==='/robots.txt'){header('Content-Type: text/plain');echo "User-agent: *\nDisallow: /panel-api/\nDisallow: /admin\nDisallow: /vendor\nDisallow: /customer\nDisallow: /saved\n";if(empty($menu['demo'])) echo "Sitemap: $site/sitemap.xml\n";exit;}header('Content-Type: application/xml');$paths=[];if(empty($menu['demo'])){$catalog=requestJson($base.'/api/v1/sitemap');$paths=['/','/privacy-policy','/terms-of-service','/brands','/products','/deals','/stores'];foreach(requestJson($base.'/api/v1/brands') as $brand)if($brand['product_count']>0)$paths[]='/brand/'.rawurlencode($brand['slug']);foreach($menu['categories'] as $r)$paths[]='/category/'.$r['slug'];foreach($menu['stores'] as $r)$paths[]='/store/'.$r['slug'];foreach($catalog['slugs'] as $r)$paths[]='/product/'.rawurlencode($r);foreach($catalog['variants']??[] as $r)$paths[]='/product/'.rawurlencode($r['slug']).'?sku='.rawurlencode($r['sku']);}echo '<?xml version="1.0" encoding="UTF-8"?>';
$ns='http://www.sitemaps.org/schemas/sitemap/0.9';
$parts=(int)ceil(count($paths)/40000);
if($parts>1 && !isset($_GET['part'])){
    echo '<sitemapindex xmlns="'.$ns.'">';
    for($i=1;$i<=$parts;$i++)echo '<sitemap><loc>'.$site.'/sitemap.xml?part='.$i.'</loc></sitemap>';
    echo '</sitemapindex>';exit;
}
$part=filter_var($_GET['part']??1,FILTER_VALIDATE_INT);
if(!$part || $part<1 || $part>max(1,$parts)){http_response_code(404);exit;}
echo '<urlset xmlns="'.$ns.'">';
foreach(array_slice($paths,($part-1)*40000,40000) as $p)echo '<url><loc>'.htmlspecialchars($site.$p,ENT_XML1).'</loc></url>';
echo '</urlset>';exit;
}
$headers=['Accept: application/json'];if($panel && isset($_SERVER['HTTP_COOKIE']))$headers[]='Cookie: '.$_SERVER['HTTP_COOKIE'];
if($method==='POST'){if(!$news)$headers[]='X-CSRF-TOKEN: '.$_SERVER['HTTP_X_CSRF_TOKEN'];$ct=$_SERVER['CONTENT_TYPE']??'';if(str_starts_with($ct,'multipart/form-data')){$body=$_POST;foreach($_FILES as $key=>$f){if(is_array($f['name'])){foreach($f['name'] as $i=>$name){if($f['error'][$i]===UPLOAD_ERR_OK)$body[$key.'['.$i.']']=new CURLFile($f['tmp_name'][$i],$f['type'][$i],$name);}}elseif($f['error']===UPLOAD_ERR_OK)$body[$key]=new CURLFile($f['tmp_name'],$f['type'],$f['name']);}}elseif(str_starts_with($ct,'application/json')){$headers[]='Content-Type: application/json';$body=file_get_contents('php://input');}else stop(415,'Unsupported content type');}
$c=curl_init($base.$path.($query!==''?'?'.$query:''));
header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
curl_setopt_array($c,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>120,CURLOPT_HEADERFUNCTION=>function($c,$line)use($panel){$n=strlen($line);if(preg_match('~^HTTP/\S+ (\d+)~',$line,$m))http_response_code((int)$m[1]);elseif(stripos($line,'Set-Cookie:')===0 && $panel){header(trim(preg_replace('/;\s*Domain=[^;\r\n]+/i','',$line)),false);}elseif(preg_match('/^(Content-Type|Content-Disposition|Location):/i',$line))header(trim($line));return $n;}]);
if($method==='POST')curl_setopt($c,CURLOPT_POSTFIELDS,$body);
if($saved){curl_setopt($c,CURLOPT_RETURNTRANSFER,true);$raw=curl_exec($c);$data=json_decode($raw?:'{}',true);if(empty($data['items'][0]))stop(404,'Not found');echo json_encode($data['items'][0]);}else{curl_setopt($c,CURLOPT_WRITEFUNCTION,function($c,$chunk){echo $chunk;return strlen($chunk);});if(curl_exec($c)===false && !headers_sent())stop(502,'Backend unavailable');}curl_close($c);
