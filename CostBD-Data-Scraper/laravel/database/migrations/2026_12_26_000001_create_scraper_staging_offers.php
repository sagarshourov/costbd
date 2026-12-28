<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('scraper_staging_offers', function (Blueprint $table) {
            $table->id();
            $table->string('identity', 64)->unique();
            $table->unsignedBigInteger('scraper_source_id');
            $table->unsignedBigInteger('scraper_product_id')->index();
            $table->unsignedBigInteger('scraper_offer_id');
            $table->string('external_id', 1000);
            $table->string('name', 500);
            $table->string('store', 255);
            $table->decimal('price', 14, 4);
            $table->string('currency', 3);
            $table->json('payload');
            $table->string('payload_hash', 64);
            $table->string('status', 24)->default('pending')->index();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('scraper_staging_offers'); }
};
