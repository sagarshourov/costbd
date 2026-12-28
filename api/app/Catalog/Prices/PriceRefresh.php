<?php

namespace App\Catalog\Prices;

use App\Catalog\PriceWriter;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PriceRefresh
{
    public function __construct(private ProductPrice $parser, private PriceWriter $writer) {}

    public function offers(): Builder
    {
        return DB::table('offers as o')->join('stores as s', 'o.store_id', '=', 's.id')
            ->join('variants as v', 'v.id', '=', 'o.variant_id')
            ->where('o.purchase_type', 'external')->whereNotNull('o.url')->where('o.url', '<>', '')
            ->select(['o.id', 'o.url', 'o.price_minor', 'o.delivery_minor', 'o.in_stock', 'o.variant_id',
                'o.store_id', 'o.external_key', 'o.observed_at', 's.host', 's.fresh_minutes', 'v.sku']);
    }

    public function pending(string $day): Builder
    {
        return $this->offers()->leftJoin('costbd_price_checks as c', 'c.offer_id', '=', 'o.id')
            ->where(fn ($q) => $q->whereNull('c.checked_at')->orWhere('c.checked_at', '<', $day)
                ->orWhereIn('c.status', ['host_paused', 'http_403', 'http_429', 'http_503']))
            ->orderBy('c.checked_at')->orderBy('o.id');
    }

    public function process(object $row, array $page, bool $apply): array
    {
        $minor = null;
        $stock = null;
        try {
            if (isset($page['error'])) {
                throw new DomainException($page['error']);
            }
            $product = $this->parser->read($page['html'], $row->url);
            $minor = $product['minor'];
            $stock = $product['in_stock'];
            $old = (int) $row->price_minor;
            // Large movements can signal a variant change, booking amount or broken page.
            if ($minor !== null && $old > 0 && abs($minor - $old) * 100 > $old * 50) {
                throw new DomainException('review_change');
            }
            $status = match (true) {
                ($product['upcoming'] ?? false) => 'upcoming',
                $stock === false => 'out_of_stock',
                $stock === true && ! $row->in_stock => 'restocked',
                $minor === $old => 'unchanged',
                default => 'changed',
            };
            if ($apply) {
                DB::transaction(function () use ($row, $minor, $status, $stock) {
                    $current = $this->offers()->where('o.id', $row->id)->lockForUpdate()->first();
                    if (! $current || (array) $current !== (array) $row) {
                        throw new DomainException('edited_during_check');
                    }
                    $now = now('UTC');
                    if ($now->toDateTimeString() <= $current->observed_at) {
                        throw new DomainException('newer_observation');
                    }
                    $result = $this->writer->record((object) ['id' => $row->store_id, 'fresh_minutes' => $row->fresh_minutes], [
                        'external_key' => $row->external_key, 'sku' => $row->sku, 'price_minor' => $minor ?? (int) $current->price_minor,
                        'delivery_minor' => $row->delivery_minor, 'in_stock' => $stock ?? $current->in_stock,
                        'observed_at' => $now->toIso8601ZuluString(),
                    ]);
                    if ($result['status'] !== 'updated') {
                        throw new DomainException('observation_conflict');
                    }
                    $this->save($row, $status, $minor);
                }, 3);
            }
        } catch (DomainException|HttpExceptionInterface $e) {
            $stock = null;
            $status = $e instanceof DomainException ? $e->getMessage() : 'observation_conflict';
            if ($apply) {
                $this->save($row, $status, $minor);
            }
        }

        return ['status' => $status, 'minor' => $minor, 'in_stock' => $stock];
    }

    private function save(object $row, string $status, ?int $minor): void
    {
        DB::table('costbd_price_checks')->updateOrInsert(['offer_id' => $row->id], [
            'checked_at' => now('UTC')->toDateTimeString(), 'status' => $status,
            'old_minor' => $row->price_minor, 'found_minor' => $minor,
        ]);
    }
}
