<?php
// Shared hosting entry point. All upstream destinations are fixed.
const SITE='https://costbd.com';
const API='https://api.costbd.com';
function esc($s){return htmlspecialchars($s, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function jsonText($v){return json_encode($v,JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
function plain($value){return trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags((string)$value),ENT_QUOTES|ENT_HTML5,'UTF-8')));}
function getPublic($url,$accept='application/json'){
    if(!function_exists('curl_init'))return [503,''];
    $c=curl_init($url);
    $body='';
    curl_setopt_array($c,[CURLOPT_HTTPHEADER=>['Accept: '.$accept],CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>15,
        CURLOPT_FOLLOWLOCATION=>false,CURLOPT_ENCODING=>'',CURLOPT_WRITEFUNCTION=>static function($c,$chunk)use(&$body){
            if(strlen($body)+strlen($chunk)>8388608)return 0;
            $body.=$chunk;return strlen($chunk);
        }]);
    $ok=curl_exec($c);
    return [$ok?curl_getinfo($c,CURLINFO_RESPONSE_CODE):503,$body];
}
function catalog($endpoint){
    [$status,$raw]=getPublic(API.'/api/v1/'.$endpoint);
    $data=json_decode($raw,true);
    if($status!==200 || !is_array($data))errorPage($status===404?404:503);
    return $data;
}
function errorPage($status){
    http_response_code($status);header('X-Robots-Tag: noindex');header('Cache-Control: no-store');
    if($status===503)header('Retry-After: 60');
    echo file_get_contents(__DIR__.'/index.html');exit;
}
function photo($value){
    $v=trim((string)$value);
    if(str_starts_with($v,'/')&&!str_starts_with($v,'//'))$v=SITE.$v;
    return preg_match('~^https://~i',$v)&&filter_var($v,FILTER_VALIDATE_URL)?$v:'';
}
function makeCard($source){
    [$status,$raw]=getPublic($source,'image/*');
    $size=@getimagesizefromstring($raw);
    if($status===200 && $size && $size[0]*$size[1]<=10000000 && in_array($size[2],[1,2,3,18],true)
        && function_exists('imagecreatefromstring') && ($image=@imagecreatefromstring($raw))){
        $canvas=imagecreatetruecolor(1200,630);
        imagefill($canvas,0,0,imagecolorallocate($canvas,255,255,255));
        $scale=min(1140/$size[0],590/$size[1]);
        $w=(int)round($size[0]*$scale);$h=(int)round($size[1]*$scale);
        imagecopyresampled($canvas,$image,intdiv(1200-$w,2),intdiv(630-$h,2),0,0,$w,$h,$size[0],$size[1]);
        header('Content-Type: image/jpeg');header('Cache-Control: public, max-age=86400');
        imagejpeg($canvas,null,90);exit;
    }
    header('Location: '.$source,true,302);exit;
}
$path=rtrim(explode('?',$_SERVER['REQUEST_URI'],2)[0],'/')?:'/';
header('X-Content-Type-Options: nosniff');
if(preg_match('~^/share/(catalog|upload)/([a-z0-9_-]+\.(?:webp|png|jpe?g|gif))\.jpg$~iD',$path,$m))
    makeCard(($m[1]==='catalog'?'https://price.bd/storage/products/':API.'/uploads/').$m[2]);
$url=SITE.$path;
$title='Compare prices & find deals in Bangladesh | CostBD';
$desc='Compare product prices, availability and delivery charges from stores across Bangladesh on CostBD.';
$image=SITE.'/skin/scene0.webp';$alt='CostBD';$schema=[];$crumbs=[['Home',SITE.'/']];
$extra='';$body='';$detail=null;$heading='';$noindex=false;
if(preg_match('~^/product/([a-z0-9-]+)$~D',$path,$m)){
    $sku=$_GET['sku']??'';
    if(!is_string($sku)||strlen($sku)>512)errorPage(404);
    $detail=catalog('products/'.$m[1].($sku!==''?'?sku='.rawurlencode($sku):''));
    $p=$detail['product']??[];$s=$detail['selected']??[];
    if(empty($p['name'])||!isset($s['sku'],$detail['variants'][0]['sku']))errorPage(503);
    $url=SITE.'/product/'.rawurlencode($p['slug']);
    if($s['sku']!==$detail['variants'][0]['sku'])$url.='?sku='.rawurlencode($s['sku']);
    $oldSlug=preg_match('/-csv-[0-9a-f]{20}$/D',$m[1]) && $m[1]!==$p['slug'];
    $oldSku=preg_match('/^CSV-[0-9a-f]{64}$/iD',$sku) && $sku!==$s['sku'];
    if ($oldSlug || $oldSku || ($sku!=='' && $sku===$detail['variants'][0]['sku'])) {
        $extras=$_GET;
        unset($extras['sku']);
        if ($extras) $url.=(str_contains($url,'?')?'&':'?').http_build_query($extras,'','&',PHP_QUERY_RFC3986);
        header('Location: '.$url,true,301);
        exit;
    }
    $heading=plain($p['name']);$label=plain($s['label']??'');
    $key=fn($v)=>strtolower(preg_replace('/[^\pL\pN]/u','',$v));
    if(!in_array($key($label),['default','standard','regular'],true)&&!str_contains($key($heading),$key($label)))$heading.=' '.$label;
    $title=plain($p['meta_title']??'')?:"$heading Price in Bangladesh | CostBD";
    $copy=plain($p['description']??'');
    $desc=plain($p['meta_description']??'')?:(function_exists('mb_substr') && mb_strlen($copy)>=50?mb_substr($copy,0,160):"Compare $heading prices in Bangladesh. Check store offers, availability and delivery charges on CostBD.");
    $pictures=array_values(array_unique(array_filter(array_map('photo',[$p['image']??'',...($p['gallery']??[])]))));
    $image=$pictures[0]??$image;$alt=$heading;
    if(function_exists('imagejpeg') && preg_match('~^https://(price\.bd/storage/products|(?:api\.)?costbd\.com/uploads)/([a-z0-9_-]+\.(?:webp|png|jpe?g|gif))$~iD',$image,$match)){
        $image=SITE.'/share/'.(str_starts_with($match[1],'price.bd')?'catalog':'upload').'/'.$match[2].'.jpg';
        $extra='<meta property="og:image:type" content="image/jpeg"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">';
    }
    $detail['share_image']=$image;
    $product=['@context'=>'https://schema.org','@type'=>'Product','name'=>$heading,'sku'=>$s['sku'],'url'=>$url,'description'=>$desc];
    if($pictures)$product['image']=$pictures;
    if(!empty($p['brand']))$product['brand']=['@type'=>'Brand','name'=>$p['brand']];
    $prices=array_filter(array_column($detail['offers']??[],'price_minor'),fn($v)=>is_numeric($v)&&$v>0);
    if($prices){
        $product['offers']=['@type'=>'AggregateOffer','priceCurrency'=>'BDT','lowPrice'=>min($prices)/100,'highPrice'=>max($prices)/100,'offerCount'=>count($prices)];
        $extra.='<meta property="product:price:amount" content="'.(min($prices)/100).'"><meta property="product:price:currency" content="BDT">';
    }
    $schema[]=$product;
    if(!empty($p['category_slug']))$crumbs[]=[$p['category'],SITE.'/category/'.rawurlencode($p['category_slug'])];
    $body='<script type="application/json" id="initial-product">'.jsonText($detail).'</script>';
}elseif($path==='/'){
    $schema[]=['@context'=>'https://schema.org','@type'=>'WebSite','name'=>'CostBD','url'=>$url];
}else{
    $heading=['/brands'=>'All brands','/products'=>'All products','/stores'=>'All stores','/deals'=>'Today’s deals'][$path]??'';
    if(preg_match('~^/(brand|store|category)/([a-z0-9-]+)$~D',$path,$m)){
        if($m[1]==='brand')$row=catalog('brands/'.$m[2]);
        else foreach(catalog('menu')[$m[1]==='store'?'stores':'categories'] as $item)if($item['slug']===$m[2]){$row=$item;break;}
        $heading=plain($row['name']??'');
        $image=photo($row['logo']??$row['image']??'')?:$image;
    }
    if(!$heading)errorPage(404);
    $title=$heading.' | CostBD Bangladesh';$alt=$heading;
    $desc="Explore $heading on CostBD. Compare current prices, stock and delivery charges from stores across Bangladesh.";
    $noindex=(bool)array_intersect(array_keys($_GET),['q','sort','brand','sku','category','min_price','max_price','deals']);
    $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT);
    if($page>1 && !in_array($path,['/stores','/brands'])){$url.='?page='.$page;$title.=' · Page '.$page;}
}
if($heading && !$noindex){
    $crumbs[]=[$heading,$url];$items=[];
    foreach($crumbs as [$name,$link])$items[]=['@type'=>'ListItem','position'=>count($items)+1,'name'=>$name,'item'=>$link];
    $schema[]=['@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>$items];
}
$head='<title>'.esc($title).'</title><link rel="canonical" href="'.esc($url).'">';
foreach(['description'=>$desc,'robots'=>$noindex?'noindex,follow':'index,follow,max-image-preview:large','og:type'=>$detail?'product':'website','og:site_name'=>'CostBD','og:locale'=>'en_BD','og:url'=>$url,'og:title'=>$title,'og:description'=>$desc,'og:image'=>$image,'og:image:secure_url'=>$image,'og:image:alt'=>$alt,'twitter:card'=>'summary_large_image','twitter:title'=>$title,'twitter:description'=>$desc,'twitter:image'=>$image,'twitter:image:alt'=>$alt] as $key=>$v)
    $head.='<meta '.(preg_match('/^og:/',$key)?'property':'name').'="'.$key.'" content="'.esc($v).'">';
foreach($schema as $obj)$extra.='<script type="application/ld+json">'.jsonText($obj).'</script>';
$html=file_get_contents(__DIR__.'/index.html');
$html=str_replace('<!--data-->',$body,$html);
if($heading)$html=preg_replace_callback('~<noscript>.*?</noscript>~s',fn()=>'<noscript><h1>'.esc($heading).'</h1><p>'.esc($desc).'</p><a href="/">CostBD</a></noscript>',$html,1);
header('Cache-Control: public, max-age=0, must-revalidate');
echo preg_replace_callback('~<title>.*?</title>~s',fn()=>$head.$extra,$html,1);
