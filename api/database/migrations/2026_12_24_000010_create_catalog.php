<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->enum('role', ['customer', 'editor', 'admin'])->default('customer');
        });
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80)->unique();
            $t->string('name');
            $t->string('image');
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained();
            $t->string('slug', 120)->unique();
            $t->string('brand');
            $t->string('name');
            $t->string('description', 500);
            $t->string('image');
            $t->boolean('published')->default(false);
            $t->boolean('demo')->default(false);
            $t->timestamps();
        });
        Schema::create('variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained();
            $t->string('sku', 90)->unique();
            $t->string('label');
            $t->json('specs');
            $t->unique(['product_id', 'label']);
        });
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80)->unique();
            $t->string('name');
            $t->string('host');
            $t->boolean('active')->default(false);
            $t->boolean('demo')->default(false);
            $t->unsignedInteger('fresh_minutes')->default(1440);
            $t->char('token_hash', 64)->nullable();
        });
        Schema::create('offers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->constrained();
            $t->foreignId('store_id')->constrained();
            $t->string('external_key', 120);
            $t->unique(['store_id', 'external_key']);
            $t->unique(['variant_id', 'store_id']);
            $t->text('url')->nullable();
            $t->boolean('enabled')->default(false);
            $t->boolean('affiliate')->default(false);
            $t->boolean('in_stock')->default(false);
            $t->unsignedBigInteger('price_minor');
            $t->unsignedBigInteger('delivery_minor')->nullable();
            $t->unsignedBigInteger('reference_minor')->nullable();
            $t->dateTime('deal_ends_at')->nullable();
            $t->dateTime('observed_at');
            $t->dateTime('fresh_until')->index();
            $t->index(['variant_id', 'enabled', 'in_stock', 'price_minor']);
        });
        Schema::create('price_observations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('offer_id')->constrained();
            $t->unsignedBigInteger('price_minor');
            $t->unsignedBigInteger('delivery_minor')->nullable();
            $t->boolean('in_stock');
            $t->dateTime('observed_at');
            $t->unique(['offer_id', 'observed_at']);
        });
        Schema::create('outbound_clicks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('offer_id')->constrained();
            $t->uuid('event_id')->unique();
            $t->dateTime('occurred_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['outbound_clicks', 'price_observations', 'offers', 'stores', 'variants', 'products', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};
