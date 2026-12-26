<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('homepage_settings',function(Blueprint $t){$t->unsignedTinyInteger('id')->primary();$t->json('settings');$t->timestamps();}); }
 public function down(): void { Schema::dropIfExists('homepage_settings'); }
};
