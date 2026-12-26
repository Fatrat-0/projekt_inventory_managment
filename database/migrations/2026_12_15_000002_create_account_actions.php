<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('account_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('purpose', 32);
            $table->string('email');
            $table->string('token_hash', 64)->unique();
            $table->unsignedInteger('access_version');
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('delivery', 16)->default('pending');
            $table->timestamps();
            $table->index(['user_id', 'purpose']);
        });
    }
    public function down(): void
    {
        if (app()->environment('testing')) { Schema::dropIfExists('account_actions'); return; }
        throw new LogicException('A beváltott biztonsági hivatkozások előzményeit nem szabad vakon törölni.');
    }
};
