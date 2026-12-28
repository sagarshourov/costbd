<?php

namespace App\Catalog\Prices;

use DomainException;
use DOMDocument;
use DOMXPath;

final class ProductPrice
{
    // Only read product-level fields. Never scan page text for the first or lowest number.
    public function minor(string $html, string $url): int
    {
        return $this->read($html, $url)['minor'] ?? throw new DomainException('not_in_stock');
    }

    /** @return array{minor: ?int, in_stock: ?bool, upcoming?: bool} */
    public function read(string $html, string $url): array
    {
        if (trim($html) === '') {
            throw new DomainException('empty_page');
        }
        $doc = new DOMDocument;
        if (! @$doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT)) {
            throw new DomainException('invalid_html');
        }
        $xp = new DOMXPath($doc);
        $this->sameProduct($url, $xp->evaluate('string(//link[@rel="canonical"]/@href)'));
        $availability = [];
        $offersToPrice = [];
        $prices = [];
        foreach ($xp->query('//script[@type="application/ld+json"]') as $script) {
            $json = json_decode(trim($script->textContent), true, 64);
            if (! is_array($json)) {
                continue;
            }
            foreach ($this->products($json) as $product) {
                $offers = $product['offers'] ?? [];
                if (! is_array($offers) || ! $offers) {
                    continue;
                }
                foreach (array_is_list($offers) ? $offers : [$offers] as $offer) {
                    if (! is_array($offer) || ($offer['@type'] ?? 'Offer') !== 'Offer') {
                        throw new DomainException('ambiguous_offer');
                    }
                    $this->sameProduct($url, (string) ($offer['url'] ?? ''));
                    $this->collectAvailability($availability, $offer['availability'] ?? null);
                    $offersToPrice[] = $offer;
                }
            }
        }
        foreach ($xp->query('//*[@itemprop="availability"]') as $node) {
            $this->collectAvailability($availability, $node->getAttribute('href')
                ?: $node->getAttribute('content') ?: $node->textContent);
        }
        foreach ($xp->query('//meta[@property="product:availability" or @name="product:availability" or @property="og:availability"]/@content') as $node) {
            $this->collectAvailability($availability, $node->nodeValue);
        }
        // Fusion Tech combines schema.org/OutOfStock with "Up Coming" in Open Graph.
        $upcoming = isset($availability['upcoming']);
        if ((isset($availability['available']) && count($availability) > 1)
            || ($upcoming && isset($availability['sold']))) {
            throw new DomainException('conflicting_stock');
        }
        $stock = $availability ? reset($availability) : null;
        // A sold-out page can have an absent, zero or obsolete price. Never use it.
        if ($stock === false && ! $upcoming) {
            return ['minor' => null, 'in_stock' => false];
        }
        foreach ($offersToPrice as $offer) {
            if (isset($offer['priceValidUntil']) && is_string($offer['priceValidUntil'])
                && preg_match('/^\d{4}-\d{2}-\d{2}/', $offer['priceValidUntil'])
                && substr($offer['priceValidUntil'], 0, 10) < now('Asia/Dhaka')->toDateString()) {
                throw new DomainException('expired_price');
            }
            if ($upcoming && ! isset($offer['price'])) {
                continue;
            }
            $prices[] = $this->amount($offer['price'] ?? null, $offer['priceCurrency'] ?? null);
        }
        // Star Tech publishes the regular price in Open Graph, the sale price in itemprop.
        $nodes = $xp->query('//*[@itemprop="price" and @content]');
        if ($nodes->length > 0) {
            $currencies = $xp->query('//*[@itemprop="priceCurrency"]/@content');
            if (! $currencies->length) {
                throw new DomainException('missing_currency');
            }
            foreach ($currencies as $currency) {
                if (strtoupper(trim($currency->nodeValue)) !== 'BDT') {
                    throw new DomainException('currency_mismatch');
                }
            }
            foreach ($nodes as $node) {
                $prices[] = $this->amount($node->getAttribute('content'), 'BDT');
            }
        }
        // For upcoming listings require all published product prices to agree.
        if (! $prices || $upcoming) {
            foreach (['product:price', 'og:price'] as $prefix) {
                $currency = $xp->evaluate("string(//meta[@property='{$prefix}:currency']/@content)");
                foreach ($xp->query("//meta[@property='{$prefix}:amount']/@content") as $node) {
                    $prices[] = $this->amount($node->nodeValue, $currency);
                }
            }
        }
        if ($upcoming && ! $prices) {
            return ['minor' => null, 'in_stock' => false, 'upcoming' => true];
        }
        if (! $prices || count(array_unique($prices)) !== 1) {
            throw new DomainException($prices ? 'ambiguous_price' : 'price_missing');
        }

        return ['minor' => $prices[0], 'in_stock' => $stock, 'upcoming' => $upcoming];
    }

    private function products(array $data): iterable
    {
        if (array_is_list($data)) {
            foreach ($data as $item) {
                if (is_array($item)) {
                    yield from $this->products($item);
                }
            }

            return;
        }
        if (in_array('Product', (array) ($data['@type'] ?? []), true)) {
            yield $data;
        }
        foreach (['@graph', 'mainEntity'] as $key) {
            if (is_array($data[$key] ?? null)) {
                yield from $this->products($data[$key]);
            }
        }
    }

    private function collectAvailability(array &$states, mixed $value): void
    {
        if (is_array($value) && isset($value['@id'])) {
            $value = $value['@id'];
        }
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return;
        }
        if (! is_string($value)) {
            throw new DomainException('unknown_stock');
        }
        $text = preg_replace('~^https?://(?:www\.)?schema\.org/~i', '', rtrim(trim($value), '/'));
        $state = match (strtolower(preg_replace('/[\s_-]+/', '', $text))) {
            'instock', 'limitedavailability', 'available' => 'available',
            'outofstock' => 'unavailable',
            'soldout', 'discontinued' => 'sold',
            'upcoming', 'comingsoon' => 'upcoming',
            default => throw new DomainException('unknown_stock'),
        };
        $states[$state] = $state === 'available';
    }

    private function sameProduct(string $url, string $canonical): void
    {
        if ($canonical === '') {
            return;
        }
        $host = static fn ($u) => preg_replace('/^www\./', '', strtolower((string) parse_url($u, PHP_URL_HOST)));
        $path = static fn ($u) => rtrim(rawurldecode((string) parse_url($u, PHP_URL_PATH)), '/');
        if (($host($canonical) && $host($canonical) !== $host($url)) || $path($canonical) !== $path($url)) {
            throw new DomainException('different_product');
        }
    }

    private function amount(mixed $number, mixed $currency): int
    {
        if (! is_string($currency) || strtoupper(trim($currency)) !== 'BDT') {
            throw new DomainException('currency_mismatch');
        }
        if ((! is_string($number) && ! is_int($number) && ! is_float($number))
            || ! preg_match('/^(\d{1,10}|\d{1,3}(?:,\d{3}){1,3})(?:\.(\d{1,2})0*)?$/D', trim((string) $number), $m)) {
            throw new DomainException('invalid_price');
        }
        $minor = 100 * (int) str_replace(',', '', $m[1]) + (int) str_pad($m[2] ?? '', 2, '0');
        if ($minor < 1 || $minor > 100000000000) {
            throw new DomainException('invalid_price');
        }

        return $minor;
    }
}
