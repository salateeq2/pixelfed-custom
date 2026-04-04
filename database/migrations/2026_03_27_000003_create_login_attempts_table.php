<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Login attempts table.
     *
     * Stores every login attempt (success and failure) from the mobile app.
     * Phase 1: written on every login call.
     * Phase 5: read by suspicious-login detection and velocity checks.
     *
     * Rows are never updated — this is an append-only audit log.
     * Old rows can be pruned by a scheduled job (>90 days).
     */
    public function up(): void
    {
        Schema::create('login_attempts', function (Blueprint $table) {
            $table->id();

            // Null when the email does not match any user (unknown attacker).
            $table->unsignedBigInteger('user_id')->nullable();

            // Always record the submitted email even for unknown users.
            $table->string('email', 255);

            // IPv4 or IPv6.
            $table->string('ip_address', 45);

            $table->text('user_agent')->nullable();

            // A hash of the device fingerprint sent by the mobile app.
            // Phase 1: stored but not yet used for enforcement.
            $table->string('device_hash', 64)->nullable();

            $table->boolean('succeeded')->default(false);

            // Short code identifying why a login failed.
            // Examples: invalid_credentials | rate_limited | unverified_email
            $table->string('failure_reason', 60)->nullable();

            // The timestamp of the attempt. Using created_at for queries
            // but keeping a dedicated column for explicit semantics.
            $table->timestamp('attempted_at')->useCurrent();

            $table->index('email', 'idx_login_attempts_email');
            $table->index('ip_address', 'idx_login_attempts_ip');
            $table->index('user_id', 'idx_login_attempts_user_id');
            $table->index('attempted_at', 'idx_login_attempts_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_attempts');
    }
};
