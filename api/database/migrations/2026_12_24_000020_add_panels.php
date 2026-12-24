<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 24)->default('customer')->change();
            $t->foreignId('store_id')->nullable()->constrained();
            $t->boolean('demo')->default(false);
            $t->boolean('active')->default(true);
        });
        Schema::create('watchlist', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->constrained();
            $t->unsignedBigInteger('target_minor')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'variant_id']);
        });
        Schema::create('panel_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('action');
            $t->unsignedBigInteger('record_id');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('panel_events');
        Schema::dropIfExists('watchlist');
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('store_id');
            $t->dropColumn(['active', 'demo']);
        });
        DB::table('users')->where('role', 'vendor')->update(['role' => 'customer']);
        Schema::table('users', fn (Blueprint $t) => $t->enum('role', ['customer', 'editor', 'admin'])->default('customer')->change());
    }
};
