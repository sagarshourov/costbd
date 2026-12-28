<?php

namespace App\Console\Commands;

use App\Catalog\PriceBdResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;
use Symfony\Component\Console\Output\OutputInterface;

final class ResolvePriceBd extends Command
{
    protected $signature = 'costbd:resolve-pricebd
        {--apply : Write matching merchant URLs to offers.url}
        {--limit=0 : Maximum candidates to check (0 for all)}
        {--after=0 : Start after this CostBD offer ID}
        {--offer= : Check only one CostBD offer ID}';

    protected $description = 'Preview or replace price.bd/go links on external offers';

    public function handle(PriceBdResolver $resolver): int
    {
        foreach (['limit', 'after', 'offer'] as $option) {
            $value = $this->option($option);
            if ($value === null && $option === 'offer') {
                continue;
            }
            if (filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $option === 'offer' ? 1 : 0]]) === false) {
                $this->error("Invalid --$option.");

                return self::INVALID;
            }
        }
        $limit = (int) $this->option('limit');
        $apply = (bool) $this->option('apply');
        $last = (int) $this->option('after');
        $query = $resolver->candidates($last, $this->option('offer') ? (int) $this->option('offer') : null);

        $this->info($apply ? 'Apply mode. Only matching offers.url values will change.' : 'Preview mode. No database writes.');
        $checked = $matched = $skipped = 0;
        $paused = false;
        foreach ($query->lazyById(100) as $row) {
            if ($checked > 0) {
                Sleep::for(1100)->milliseconds();
            }
            $result = $resolver->resolveOffer($row->id, $apply);
            $this->output->writeln("#{$row->id} [{$result['status']}] {$result['message']}", OutputInterface::OUTPUT_RAW);
            if ($result['status'] === 'paused') {
                $paused = true;
                break;
            }
            $result['status'] === 'skipped' ? $skipped++ : $matched++;
            $last = $row->id;
            if (++$checked === $limit) {
                break;
            }
        }
        $label = $apply ? 'Updated' : 'Would update';
        $this->line("Checked $checked. $label $matched. Skipped $skipped. Last completed offer ID $last.");
        if ($paused || ($limit && $checked === $limit)) {
            $this->line("To continue with the same options, set --after=$last.");
        }

        return $paused ? self::FAILURE : self::SUCCESS;
    }
}
