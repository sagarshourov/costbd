<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'brand_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            });
        }
        // Keep the existing display name and leave unresolved legacy rows untouched.
        DB::statement('UPDATE products SET brand_id = (
            SELECT MIN(b.id) FROM brands b WHERE b.name = products.brand HAVING COUNT(*) = 1
        ) WHERE brand_id IS NULL');
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('brand_id'));
    }
};
