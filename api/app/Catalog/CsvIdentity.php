<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CsvIdentity
{
    public static function slug(string $name, string $model): string
    {
        $base = Str::slug($name) ?: Str::slug($model) ?: 'product';
        return self::available('products', 'slug', $base, 110);
    }

    public static function sku(string $source, string $slug): string
    {
        $base = Str::slug($source);
        if (!$base || preg_match('/(?:^|-)csv-[a-f0-9]{20,}$|[a-f0-9]{32,}/i', $base)) {
            $base = $slug;
        }
        return self::available('variants', 'sku', strtoupper($base), 80);
    }

    private static function available(string $table, string $field, string $base, int $limit): string
    {
        for ($i = 1; ; $i++) {
            $suffix = $i === 1 ? '' : '-'.$i;
            $candidate = rtrim(substr($base, 0, $limit - strlen($suffix)), '-').$suffix;
            if (!DB::table($table)->where($field, $candidate)->exists()) return $candidate;
        }
    }

    public static function publicSku(string $sku): string
    {
        if (!preg_match('/^CSV-[0-9a-f]{64}$/iD', $sku)) return $sku;
        return DB::table('csv_import_keys as k')->join('variants as v','v.id','=','k.variant_id')
            ->where('k.source_key',$sku)->value('v.sku') ?? $sku;
    }

    public static function publicSlug(string $slug): string
    {
        if (!preg_match('/-csv-[0-9a-f]{20}$/D', $slug)) return $slug;
        return DB::table('csv_import_keys as k')->join('products as p','p.id','=','k.product_id')
            ->where('k.source_key',$slug)->value('p.slug') ?? $slug;
    }

    public static function convertExisting(): void
    {
        DB::table('products')->where('slug','like','%-csv-%')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                if (!preg_match('/-csv-[0-9a-f]{20}$/D', $row->slug)) continue;
                DB::transaction(function () use ($row) {
                    $p = DB::table('products')->where('id',$row->id)->lockForUpdate()->first();
                    if (!$p || $p->slug !== $row->slug) return;
                    $variants = DB::table('variants')->where('product_id',$p->id)->orderBy('id')->lockForUpdate()->get();
                    $imports = $variants->filter(fn($v)=>preg_match('/^CSV-[0-9a-f]{64}$/D',$v->sku));
                    if ($imports->isEmpty()) return;
                    $slug = self::slug($p->name, substr($p->slug,0,-25));
                    DB::table('csv_import_keys')->insert(['source_key'=>$p->slug,'product_id'=>$p->id]);
                    DB::table('products')->where('id',$p->id)->update(['slug'=>$slug]);
                    foreach ($imports as $v) self::convertVariant($v,$slug);
                });
            }
        });
        // Moved variants may be attached to a manually created product after a merge.
        DB::table('variants')->where('sku','like','CSV-%')->chunkById(200,function ($rows) {
            foreach ($rows as $v) {
                if (!preg_match('/^CSV-[0-9a-f]{64}$/D',$v->sku)) continue;
                DB::transaction(function () use ($v) {
                    $slug=DB::table('products')->where('id',$v->product_id)->value('slug');
                    self::convertVariant($v,$slug);
                });
            }
        });
    }

    private static function convertVariant(object $v,string $slug): void
    {
        $sku = self::sku($v->label,$slug);
        DB::table('csv_import_keys')->insert(['source_key'=>$v->sku,'variant_id'=>$v->id]);
        $change=['sku'=>$sku];
        if (preg_match('/^CSV-[0-9a-f]{64}$/iD',$v->label)) $change['label']=$sku;
        DB::table('variants')->where('id',$v->id)->update($change);
    }
}
