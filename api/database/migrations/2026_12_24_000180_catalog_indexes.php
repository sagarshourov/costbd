<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', fn(Blueprint $t) => $t->index(['demo','published','category_id'], 'catalog_visible_categories'));
        Schema::table('offers', fn(Blueprint $t) => $t->index(['enabled','in_stock','deal_ends_at','variant_id'], 'catalog_active_deals'));
    }
    public function down(): void
    {
        Schema::table('offers', fn(Blueprint $t) => $t->dropIndex('catalog_active_deals'));
        Schema::table('products', fn(Blueprint $t) => $t->dropIndex('catalog_visible_categories'));
    }
};
