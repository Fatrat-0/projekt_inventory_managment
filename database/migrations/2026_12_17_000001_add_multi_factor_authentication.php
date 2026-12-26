<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('mfa_secret')->nullable();
            $table->timestamp('mfa_confirmed_at')->nullable();
            $table->unsignedBigInteger('mfa_last_step')->nullable();
            $table->unsignedInteger('mfa_version')->default(0);
            $table->boolean('mfa_recovery_required')->default(false);
        });
        Schema::create('mfa_recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('mfa_version');
            $table->char('code_hash', 64)->unique();
            $table->timestamp('used_at')->nullable();
            $table->index(['user_id', 'mfa_version']);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('users')->whereNotNull('mfa_secret')->orWhere('mfa_recovery_required', true)->exists()
            || \Illuminate\Support\Facades\DB::table('mfa_recovery_codes')->exists()) {
            throw new \RuntimeException('Aktív vagy helyreállításra váró MFA-adatok mellett a migráció nem vonható vissza. Ellenőrzött mentési és helyreállítási eljárás szükséges.');
        }
        Schema::dropIfExists('mfa_recovery_codes');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['mfa_secret', 'mfa_confirmed_at', 'mfa_last_step', 'mfa_version', 'mfa_recovery_required']));
    }
};
