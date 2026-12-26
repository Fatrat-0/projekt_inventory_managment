<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('email_verification_required')->default(true);
            $table->boolean('password_reset_required')->default(false);
        });
        // Existing accounts remain honestly unverified during the explicit transition.
        DB::table('users')->where('password_change_required', false)->update(['email_verification_required' => false]);
    }

    public function down(): void
    {
        if (app()->environment('testing')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['email_verification_required', 'password_reset_required']));
            return;
        }
        // Removing security state could silently restore compromised accounts.
        throw new LogicException('A biztonsági állapotok visszaállítása külön ellenőrzött eljárást igényel.');
    }
};
