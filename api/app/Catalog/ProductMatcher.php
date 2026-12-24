<?php
namespace App\Catalog;

final class ProductMatcher
{
    public static function normalize(string $value): string
    {
        $value = strtolower($value);
        $value = preg_replace('/(\d+)\s*(gb|tb)\b/u', '$1$2', $value);
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value));
    }
    public static function score(string $a, string $b): int
    {
        $a=self::normalize($a); $b=self::normalize($b);
        if (!$a || !$b) return 0;
        if ($a===$b) return 100;
        preg_match_all('/\d+[a-z]*/', $a, $x); preg_match_all('/\d+[a-z]*/', $b, $y);
        if ($x[0] !== $y[0]) return 0;
        $x=explode(' ', $a); $y=explode(' ', $b);
        return (int) round(100*count(array_intersect(array_unique($x),array_unique($y)))/count(array_unique(array_merge($x,$y))));
    }
}
