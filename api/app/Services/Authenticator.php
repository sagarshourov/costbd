<?php
namespace App\Services;

final class Authenticator
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generate(): string
    {
        $key = '';
        for ($i=0; $i<32; $i++) $key .= self::ALPHABET[random_int(0,31)];
        return $key;
    }

    public static function verify(string $key, string $code, int $last, int $time): ?int
    {
        if (!preg_match('/^[A-Z2-7]{32}$/D', $key) || !preg_match('/^[0-9]{6}$/D', $code)) return null;
        $bits = '';
        foreach (str_split($key) as $letter) $bits .= sprintf('%05b', strpos(self::ALPHABET, $letter));
        $raw = implode('', array_map(fn($byte)=>chr(bindec($byte)), str_split($bits,8)));
        $step = intdiv($time,30);
        foreach ([$step,$step-1,$step+1] as $counter) {
            if ($counter <= $last) continue;
            $digest = hash_hmac('sha1',pack('J',$counter),$raw,true);
            $offset = ord($digest[19]) & 15;
            $number = unpack('N',substr($digest,$offset,4))[1] & 0x7fffffff;
            if (hash_equals(sprintf('%06d',$number % 1000000),$code)) return $counter;
        }
        return null;
    }
}
