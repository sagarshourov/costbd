<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('users', function(Blueprint $t) {
            $t->text('otp_secret')->nullable();
            $t->string('recovery_hash')->nullable();
            $t->bigInteger('otp_step')->default(-1);
            $t->unsignedInteger('session_version')->default(0);
        });
    }
    public function down(): void {
        Schema::table('users', fn(Blueprint $t) => $t->dropColumn(['otp_secret','recovery_hash','otp_step','session_version']));
    }
};
