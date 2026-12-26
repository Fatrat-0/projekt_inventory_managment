<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('auth_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('binding_digest',64)->unique();
            $table->unsignedBigInteger('access_version');
            $table->string('state',20);
            $table->string('auth_method',30);
            $table->timestamp('login_at')->nullable();
            $table->timestamp('authenticated_at')->nullable();
            $table->timestamp('mfa_at')->nullable();
            // Snapshots of the existing MFA proof, not another security epoch.
            $table->unsignedBigInteger('mfa_version')->nullable();
            $table->char('mfa_policy',64)->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('expires_at');
            $table->string('browser',30);
            $table->string('platform',30);
            $table->string('device_type',20);
            $table->string('masked_ip',55)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revocation_reason',40)->nullable();
            $table->index(['user_id','revoked_at','last_seen_at']);
            $table->index('expires_at');
        });
        // Explicit deployment cutover. No password, MFA or account-state mutation.
        DB::table('users')->whereNotNull('remember_token')->update(['remember_token'=>null]);
    }

    public function down(): void { Schema::dropIfExists('auth_sessions'); }
};
