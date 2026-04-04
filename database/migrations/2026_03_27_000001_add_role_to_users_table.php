<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add mobile-auth role and subscription_status columns to the users table.
     *
     * 'role' drives all authorization gates.
     * 'subscription_status' mirrors the subscriptions table for fast reads
     * without a join on every authenticated request.
     *
     * We use string columns instead of ENUM so future roles/states
     * can be added by updating a config, not running a schema migration.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Role column, defaulting to 'regular'.
            // Possible values: regular | designer | admin
            $table->string('role', 30)->default('regular')->after('email');

            // Fast-read mirror of subscriptions.status.
            // Possible values: none | trial | active | past_due | canceled | expired
            $table->string('subscription_status', 30)->default('none')->after('role');

            $table->index('role', 'idx_users_role');
            $table->index('subscription_status', 'idx_users_subscription_status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('idx_users_role');
            $table->dropIndex('idx_users_subscription_status');
            $table->dropColumn(['role', 'subscription_status']);
        });
    }
};
