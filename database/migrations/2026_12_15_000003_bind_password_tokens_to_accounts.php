<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('password_reset_tokens', function (Blueprint $table) {
            $table->unsignedBigInteger('account_id')->nullable();
            $table->unsignedInteger('account_access_version')->nullable();
        });
    }
    public function down(): void
    {
        if (!app()->environment('testing')) throw new LogicException('A tokenkötés eltávolítása ellenőrzött visszaállítást igényel.');
        Schema::table('password_reset_tokens', fn (Blueprint $table) => $table->dropColumn(['account_id', 'account_access_version']));
    }
};
