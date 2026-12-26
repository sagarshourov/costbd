<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // New installations already have the final schema. Refuse to merge or
        // delete old partitions. Some installations also contain unmarked samples.
        $settings = ['payment_settings', 'commission_settings', 'homepage_settings'];
        $indexes = [
            'brands' => 'DROP INDEX brands_demo_slug_unique, ADD UNIQUE KEY brands_slug_unique (slug)',
            'couriers' => 'DROP INDEX couriers_demo_name_unique, ADD UNIQUE KEY couriers_name_unique (name)',
            'products' => 'DROP INDEX catalog_visible_categories, ADD INDEX catalog_visible_categories (published,category_id)',
            'affiliate_publishers' => 'DROP INDEX affiliate_publishers_user_id_demo_unique, ADD UNIQUE KEY affiliate_publishers_user_id_unique (user_id)',
            'product_match_requests' => 'DROP INDEX product_match_requests_demo_status_index, ADD INDEX product_match_requests_status_index (status)',
            'stores' => '',
            'users' => '',
        ];
        $legacy = [];
        foreach (array_merge(array_keys($indexes), $settings) as $table) {
            if (!Schema::hasColumn($table, 'demo')) continue;
            if (DB::table($table)->where('demo', '<>', 0)->exists()) {
                throw new RuntimeException("Legacy sample records found in $table. Use a fresh database and transfer reviewed records only. See README.md.");
            }
            $legacy[] = $table;
        }
        if ($legacy && DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('Use a fresh database for this legacy schema. Automatic upgrades require MySQL.');
        }
        foreach ($indexes as $table => $index) {
            if (!in_array($table, $legacy, true)) continue;
            $prefix = $index === '' ? '' : $index.', ';
            DB::statement("ALTER TABLE `$table` {$prefix}DROP COLUMN `demo`");
        }
        foreach ($settings as $table) {
            if (in_array($table, $legacy, true)) {
                DB::statement("ALTER TABLE `$table` CHANGE COLUMN `demo` `id` TINYINT UNSIGNED NOT NULL");
            }
            DB::table($table)->where('id', 0)->update(['id'=>1]);
        }
    }

    public function down(): void
    {
        // The base migrations now define one catalog. Restore a backup to run old code.
    }
};
