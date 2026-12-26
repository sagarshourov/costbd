<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The phpMyAdmin import can run before or after this migration.
        if (!Schema::hasColumn('brands','logo')) {
            Schema::table('brands', fn(Blueprint $table) => $table->string('logo', 2000)->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('brands', fn(Blueprint $table) => $table->dropColumn('logo'));
    }
};
