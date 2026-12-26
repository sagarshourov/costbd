<?php

use App\Catalog\CsvIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('csv_import_keys')) {
            Schema::create('csv_import_keys',function (Blueprint $t) {
                $t->string('source_key',120)->primary();
                $t->foreignId('product_id')->nullable()->unique()->constrained('products')->cascadeOnDelete();
                $t->foreignId('variant_id')->nullable()->unique()->constrained('variants')->cascadeOnDelete();
            });
        }
        CsvIdentity::convertExisting();
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::table('csv_import_keys')->orderBy('source_key')->chunk(200,function ($rows) {
                foreach ($rows as $key) {
                    if ($key->product_id) DB::table('products')->where('id',$key->product_id)->update(['slug'=>$key->source_key]);
                    if ($key->variant_id) DB::table('variants')->where('id',$key->variant_id)->update(['sku'=>$key->source_key]);
                }
            });
        });
        Schema::drop('csv_import_keys');
    }
};
