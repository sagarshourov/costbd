<?php

namespace App\Catalog\Prices;

use App\Catalog\OfferDestination;
use DomainException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class MerchantPages
{
    public function domain(object $row): string
    {
        try {
            $host = OfferDestination::host($row->url);
        } catch (HttpExceptionInterface) {
            throw new DomainException('invalid_url');
        }
        $expected = $this->storeDomain($row->host);
        $domain = preg_replace('/^www\./', '', $host);
        if ($domain !== $expected
            || preg_match('/(^|\.)price\.bd$/i', $host)) {
            throw new DomainException('store_mismatch');
        }
        if (! trim((string) parse_url($row->url, PHP_URL_PATH), '/') && ! parse_url($row->url, PHP_URL_QUERY)) {
            throw new DomainException('homepage');
        }

        return $domain;
    }

    public function storeDomain(string $host): string
    {
        $host = strtolower(trim($host));
        if (str_contains($host, '://')) {
            $host = (string) parse_url($host, PHP_URL_HOST);
        }

        return preg_replace('/^www\./', '', rtrim($host, '/'));
    }

    // The job supplies at most one concurrent request per store domain.
    public function fetch(array $rows): array
    {
        $multi = curl_multi_init();
        $bodies = $handles = $result = $retryHeaders = [];
        try {
            foreach ($rows as $row) {
                $id = $row->id;
                $this->domain($row);
                $host = strtolower(parse_url($row->url, PHP_URL_HOST));
                $ip = $this->publicIp($host);
                if (! $ip) {
                    $result[$id] = ['error' => 'dns_unavailable'];

                    continue;
                }
                $ch = curl_init();
                $bodies[$id] = '';
                // Pin the verified public address for this TLS request. A redirect
                // cannot change the destination or send a request to an internal host.
                if (! curl_setopt_array($ch, [
                    CURLOPT_URL => $row->url, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                    CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => '',
                    CURLOPT_RESOLVE => ["$host:443:$ip"], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                    CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 10,
                    CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'CostBD/1.0 (+https://costbd.com)',
                    CURLOPT_HTTPHEADER => ['Accept: text/html, application/xhtml+xml'],
                    CURLOPT_HEADERFUNCTION => static function ($curl, $line) use (&$retryHeaders, $id) {
                        if (stripos($line, 'Retry-After:') === 0) {
                            $retryHeaders[$id] = trim(substr($line, 12));
                        }

                        return strlen($line);
                    },
                    CURLOPT_WRITEFUNCTION => static function ($curl, $part) use (&$bodies, $id) {
                        if (strlen($bodies[$id]) + strlen($part) > 4194304) {
                            return 0;
                        }
                        $bodies[$id] .= $part;

                        return strlen($part);
                    },
                ])) {
                    $result[$id] = ['error' => 'request_config'];

                    continue;
                }
                $handles[$id] = $ch;
                curl_multi_add_handle($multi, $ch);
            }
            do {
                $code = curl_multi_exec($multi, $running);
                if ($running && curl_multi_select($multi, 0.4) === -1) {
                    usleep(10000);
                }
            } while ($running && $code === CURLM_OK);
            $completed = [];
            while ($info = curl_multi_info_read($multi)) {
                $completed[spl_object_id($info['handle'])] = $info['result'];
            }
            foreach ($handles as $id => $ch) {
                $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
                if (in_array($http, [403, 429, 503], true)) {
                    // A large error body may abort the transfer after the status was received.
                    $result[$id] = ['error' => 'http_'.$http, 'retry_after' => $retryHeaders[$id] ?? null];
                } elseif ($code !== CURLM_OK || ($completed[spl_object_id($ch)] ?? null) !== CURLE_OK) {
                    $result[$id] = ['error' => 'fetch_failed'];
                } elseif ($http !== 200) {
                    $result[$id] = ['error' => 'http_'.$http];
                } elseif (! preg_match('~^(text/html|application/xhtml\+xml)(?:;|$)~i', $type)) {
                    $result[$id] = ['error' => 'invalid_content'];
                } else {
                    $result[$id] = ['html' => $bodies[$id]];
                }
            }
        } finally {
            foreach ($handles as $ch) {
                curl_multi_remove_handle($multi, $ch);
            }
            curl_multi_close($multi);
        }

        return $result;
    }

    protected function publicIp(string $host): ?string
    {
        $ips = @gethostbynamel($host);
        if (! $ips) {
            return null;
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                return null;
            }
        }

        return $ips[0];
    }
}
