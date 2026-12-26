<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->index(['parent_id','sort_order']);
        });
        Schema::create('newsletter_subscribers',function(Blueprint $table) {
            $table->id();
            $table->string('email',254)->unique();
            $table->timestamp('subscribed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_subscribers');
        Schema::table('categories', function (Blueprint $table) {
            $table->dropForeign(['parent_id']);
            $table->dropIndex(['parent_id','sort_order']);
            $table->dropColumn(['parent_id','sort_order']);
        });
    }
};
