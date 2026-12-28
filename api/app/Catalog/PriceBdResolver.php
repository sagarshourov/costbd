<?php

namespace App\Catalog;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PriceBdResolver
{
    public function candidates(int $after = 0, ?int $offerId = null): Builder
    {
        return DB::table('offers')->select('id')->where('purchase_type', 'external')
            ->where('id', '>', $after)
            ->when($offerId, fn ($q, $id) => $q->where('id', $id))
            ->where(function ($q) {
                foreach (['https://', 'http://', ''] as $scheme) {
                    foreach (['', 'www.'] as $www) {
                        $q->orWhere('url', 'like', $scheme.$www.'price.bd/go/%');
                    }
                }
            });
    }

    /** Resolve a single external offer. The default is a read-only preview.
     * @return array{status:string, message:string}
     */
    public function resolveOffer(int $offerId, bool $apply = false, ?int $actorId = null): array
    {
        $query = DB::table('offers as o')
            ->join('stores as s', 's.id', '=', 'o.store_id')
            ->where('o.id', $offerId)
            ->where('o.purchase_type', 'external')
            ->select('o.url', 'o.store_id', 'o.variant_id', 's.host');

        $offer = (clone $query)->first();
        if (! $offer || ! preg_match('~\A(?:https?://)?(?:www\.)?price\.bd/go/([0-9]{1,20})/?(?:[?#]\S*)?\z~i', trim((string) $offer->url), $matches)) {
            return $this->result('skipped', 'No matching external short link.');
        }

        // Rebuild from the numeric ID. Never send an arbitrary stored URL to the HTTP client.
        $short = 'https://price.bd/go/'.$matches[1];
        try {
            $response = Http::withoutRedirecting()->connectTimeout(5)->timeout(15)->get($short);
        } catch (ConnectionException) {
            return $this->result('paused', 'Connection failed. Retry later.');
        }

        $code = $response->status();
        if (in_array($code, [401, 403, 429], true) || $code >= 500) {
            return $this->result('paused', "Price.bd returned HTTP $code. Retry later.");
        }
        $url = trim($response->header('Location'));
        if (! in_array($code, [301, 302, 303, 307, 308], true) || $url === '' || strlen($url) > 2000) {
            return $this->result('skipped', "No usable redirect (HTTP $code).");
        }
        if (str_starts_with($url, '//')) {
            $url = 'https:'.$url;
        }
        try {
            $host = OfferDestination::host($url);
        } catch (HttpExceptionInterface) {
            return $this->result('skipped', 'Invalid or non-HTTPS destination.');
        }
        $expected = $this->normalHost($offer->host);
        if ($this->normalHost($host) !== $expected || preg_match('/(^|\.)price\.bd$/i', $host)) {
            return $this->result('skipped', "Host $host does not match an external store. Check stores.host.");
        }
        if (trim((string) parse_url($url, PHP_URL_PATH), '/') === '' && ! parse_url($url, PHP_URL_QUERY)) {
            return $this->result('skipped', 'Redirect goes to the store homepage.');
        }
        $message = "$short -> $url";
        if (! $apply) {
            return $this->result('preview', $message);
        }

        // Hold locks only for the comparison and write, never during the remote request.
        $updated = DB::transaction(function () use ($query, $offer, $offerId, $url, $actorId) {
            $current = $query->lockForUpdate()->first();
            if (! $current || (array) $current !== (array) $offer) {
                return false;
            }

            $changed = DB::table('offers')->where('id', $offerId)->update(['url' => $url]) === 1;
            if ($changed && $actorId !== null) {
                DB::table('panel_events')->insert([
                    'user_id' => $actorId, 'action' => 'admin.url-resolve',
                    'record_id' => $offerId, 'created_at' => now(),
                ]);
            }

            return $changed;
        }, 3);

        return $updated ? $this->result('updated', $message)
            : $this->result('skipped', 'Offer or store changed during lookup.');
    }

    private function normalHost(string $host): string
    {
        $host = strtolower(trim($host));
        if (str_contains($host, '://')) {
            $host = (string) parse_url($host, PHP_URL_HOST);
        }

        return preg_replace('/^www\./', '', rtrim($host, '/'));
    }

    private function result(string $status, string $message): array
    {
        return compact('status', 'message');
    }
}
