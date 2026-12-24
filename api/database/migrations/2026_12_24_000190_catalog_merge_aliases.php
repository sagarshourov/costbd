<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('products',fn(Blueprint $t)=>$t->foreignId('merged_into_id')->nullable()->constrained('products'));
  Schema::table('variants',fn(Blueprint $t)=>$t->foreignId('merged_into_id')->nullable()->constrained('variants'));
 }
 public function down(): void {
  Schema::table('variants',fn(Blueprint $t)=>$t->dropConstrainedForeignId('merged_into_id'));
  Schema::table('products',fn(Blueprint $t)=>$t->dropConstrainedForeignId('merged_into_id'));
 }
};
