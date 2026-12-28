<?php

namespace App\Console\Commands;

use App\Catalog\Prices\MerchantPages;
use App\Catalog\Prices\PriceRefresh;
use DateTimeImmutable;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

final class RefreshMerchantPrices extends Command
{
    protected $signature = 'costbd:refresh-prices
        {--scheduled : Apply one scheduled slice, only from 02:00 to 02:59 Bangladesh time}
        {--apply : Save manual checks, otherwise preview}
        {--offer= : Manually check one CostBD offer ID}
        {--limit=3 : Limit manual checks}
        {--report : Show today’s coverage and check outcomes}';

    protected $description = 'Check store product pages for current BDT selling prices and stock';

    public function handle(MerchantPages $pages, PriceRefresh $refresh): int
    {
        $scheduled = $this->option('scheduled');
        $now = now('Asia/Dhaka');
        $start = $now->copy()->startOfDay()->utc()->toDateTimeString();
        $window = $now->copy()->setTime(2, 0)->utc()->toDateTimeString();
        if ($this->option('report')) {
            $totals = DB::table('costbd_price_checks as c')->join('offers as o', 'c.offer_id', '=', 'o.id')
                ->where('o.purchase_type', 'external')->where('c.checked_at', '>=', $start)
                ->groupBy('c.status')->selectRaw('c.status, count(*) as total')->get();
            $this->table(['Today in Dhaka', 'Offers'], $totals->map(fn ($r) => [$r->status, $r->total])->all());
            $this->line('Unchecked external URLs: '.$refresh->pending($start)->count().' (includes deferred checks)');
            $this->showPauses($pages);
            $this->line('Remaining since 02:00 Dhaka: '.$refresh->pending($window)->count());

            return self::SUCCESS;
        }
        if ($scheduled && $now->hour !== 2) {
            $this->line('Outside 02:00–03:00 Asia/Dhaka.');

            return self::SUCCESS;
        }
        if (! extension_loaded('curl') || ! extension_loaded('dom')) {
            $this->error('PHP cURL and DOM are required.');

            return self::FAILURE;
        }
        $offer = $this->option('offer');
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        if (! $limit || ($offer !== null && ! filter_var($offer, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]))) {
            $this->error('Use a positive offer ID and a limit of 1 to 500.');

            return self::INVALID;
        }
        $lock = Cache::lock('costbd:refresh-prices', $scheduled ? 110 : 7200);
        if (! $lock->get()) {
            $this->warn('Price refresh already running.');

            return self::SUCCESS;
        }
        try {
            $apply = $scheduled || $this->option('apply');
            $this->line($apply ? 'Saving validated prices.' : 'Preview only. No prices will be saved.');
            $deadline = $scheduled ? min(microtime(true) + 44, microtime(true) + $now->copy()->addHour()->startOfHour()->timestamp - $now->timestamp - 12) : INF;
            $checked = 0;
            $pending = [];
            $excluded = [];
            $reported = [];
            $manualLoaded = false;
            while (microtime(true) < $deadline) {
                if (! $pending) {
                    if ($scheduled) {
                        $pending = $refresh->pending($window)
                            ->whereNotIn('o.store_id', array_keys($excluded))->limit(350)->get()->all();
                    } elseif (! $manualLoaded) {
                        $manualLoaded = true;
                        $pending = $refresh->offers()->when($offer, fn ($q) => $q->where('o.id', $offer))
                            ->orderBy('o.id')->limit($limit)->get()->all();
                    }
                    if (! $pending) {
                        break;
                    }
                }
                $batch = $domains = $errors = $storeIds = [];
                $selected = [];
                foreach ($pending as $key => $row) {
                    if (isset($excluded[$row->store_id])) {
                        unset($pending[$key]);

                        continue;
                    }
                    try {
                        $domain = $pages->domain($row);
                        if (isset($domains[$domain])) {
                            continue;
                        }
                        $pause = Cache::get('costbd:merchant-pause:'.$domain);
                        if ($pause) {
                            $excluded[$row->store_id] = true;
                            unset($pending[$key]);
                            if (! isset($reported[$domain])) {
                                $this->warn($this->pauseMessage($domain, $pause));
                                $reported[$domain] = true;
                            }

                            // No HTTP request was sent. Do not change the last check or its timestamp.
                            continue;
                        }
                        $storeIds[$domain] = $row->store_id;
                        $domains[$domain] = $row->id;
                        $batch[] = $row;
                    } catch (DomainException $e) {
                        $errors[$row->id] = ['error' => $e->getMessage()];
                    }
                    $selected[] = $row;
                    unset($pending[$key]);
                    if (count($batch) >= 6 || count($selected) >= 30) {
                        break;
                    }
                }
                if (! $selected) {
                    // Load the next page excluding paused stores, even if they filled the entire first page.
                    continue;
                }
                if (microtime(true) >= $deadline) {
                    break;
                }
                $results = $errors + ($batch ? $pages->fetch($batch) : []);
                foreach ($domains as $domain => $id) {
                    if (in_array($results[$id]['error'] ?? '', ['http_403', 'http_429', 'http_503'], true)) {
                        $pause = $this->pause($domain, $id, $results[$id]);
                        $excluded[$storeIds[$domain]] = true;
                        $reported[$domain] = true;
                        $message = $this->pauseMessage($domain, $pause);
                        $this->warn($message);
                        Log::warning('CostBD merchant paused', ['host' => $domain] + $pause);
                    }
                }
                foreach ($selected as $row) {
                    if ($scheduled && now('Asia/Dhaka')->hour !== 2) {
                        break 2;
                    }
                    $out = $refresh->process($row, $results[$row->id], $apply);
                    $checked++;
                    $amount = $out['minor'] === null ? '-' : number_format($out['minor'] / 100, 2, '.', '');
                    if ($out['status'] === 'out_of_stock') {
                        $amount = 'kept';
                    }
                    $stock = $out['in_stock'] === null ? 'preserved' : (int) $out['in_stock'];
                    $this->line(sprintf('#%d %s | BDT %.2f -> %s | in_stock %d -> %s', $row->id, $out['status'], $row->price_minor / 100, $amount, $row->in_stock, $stock));
                }
                if ($batch && ($pending || $scheduled) && microtime(true) < $deadline) {
                    Sleep::for(1100)->milliseconds();
                }
            }
            $this->info("Checked $checked offers.");
            if ($scheduled && ($checked || $now->minute === 59)) {
                $left = $refresh->pending($window)->count();
                $severity = $left && $now->minute === 59 ? 'warning' : 'info';
                Log::log($severity, 'CostBD daily prices', ['checked' => $checked, 'remaining' => $left]);
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);
            $this->error('Price refresh stopped. See the Laravel log. Completed checks are saved.');

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    private function pause(string $domain, int $id, array $response): array
    {
        $reason = $response['error'];
        $key = 'costbd:merchant-strikes:'.$domain;
        $strike = 1 + (int) Cache::get($key, 0);
        Cache::put($key, $strike, 3600);
        // Stop for the rest of the window on access denial. Limit retries for transient errors.
        $delay = ($reason === 'http_403' || $strike >= 3) ? 3600 : ($strike === 1 ? 300 : 600);
        $now = now('UTC')->timestamp;
        $header = trim((string) ($response['retry_after'] ?? ''));
        if (ctype_digit($header)) {
            $delay = max($delay, (int) $header);
        } elseif ($header !== '') {
            $date = DateTimeImmutable::createFromFormat(DATE_RFC7231, $header, new \DateTimeZone('UTC'));
            if ($date !== false) {
                $delay = max($delay, $date->getTimestamp() - $now);
            }
        }
        // Bound unreasonable or malformed dates to the supported cache timestamp range.
        $delay = min($delay, max(3600, 2147483646 - $now));
        $pause = ['reason' => $reason, 'offer' => $id, 'until' => $now + $delay];
        Cache::put('costbd:merchant-pause:'.$domain, $pause, $delay);

        return $pause;
    }

    private function pauseMessage(string $domain, mixed $pause): string
    {
        if (! is_array($pause) || ! isset($pause['until'], $pause['reason'], $pause['offer'])) {
            return "$domain | Previous one-hour pause active. Wait for expiry. No checks written.";
        }
        $time = now('Asia/Dhaka')->setTimestamp($pause['until'])->format('Y-m-d H:i:s');

        return "$domain | {$pause['reason']} on #{$pause['offer']} | Next eligible $time Dhaka";
    }

    private function showPauses(MerchantPages $pages): void
    {
        $shown = 0;
        DB::table('stores')->select(['id', 'host'])->chunkById(100, function ($stores) use ($pages, &$shown) {
            $domains = [];
            foreach ($stores as $store) {
                $domain = $pages->storeDomain($store->host);
                $domains['costbd:merchant-pause:'.$domain] = $domain;
            }
            foreach (Cache::many(array_keys($domains)) as $key => $pause) {
                if ($pause) {
                    $this->warn($this->pauseMessage($domains[$key], $pause));
                    $shown++;
                }
            }
        });
        if (! $shown) {
            $this->line('No active store pauses.');
        }
    }
}
