<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('costbd_price_checks', function (Blueprint $t) {
            $t->unsignedBigInteger('offer_id')->primary();
            $t->dateTime('checked_at')->index();
            $t->string('status', 40);
            $t->unsignedBigInteger('old_minor');
            $t->unsignedBigInteger('found_minor')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('costbd_price_checks');
    }
};
