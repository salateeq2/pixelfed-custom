<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Subscriptions table.
     *
     * One active subscription per user at any time.
     * History is preserved — rows are never deleted, only state-transitioned.
     *
     * The 'gateway' column is kept as a string so new payment providers
     * (STC Pay, Tamara, etc.) can be added without schema changes.
     */
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')
                  ->references('id')
                  ->on('users')
                  ->onDelete('cascade');

            // Which subscription plan this row belongs to.
            // Phase 1: 'designer_monthly' is the only value.
            $table->string('plan', 60)->default('designer_monthly');

            // State machine values:
            // trial | active | past_due | canceled | expired
            $table->string('status', 30)->default('active');

            // Which payment gateway processed this subscription.
            // Values: apple_iap | stripe | hyperpay | moyasar | manual
            $table->string('gateway', 40)->default('manual');

            // The subscription identifier on the gateway side.
            // Null for manual/test activations during Phase 1.
            $table->string('gateway_subscription_id', 255)->nullable();

            // The customer record on the gateway side (e.g. Stripe customer ID).
            $table->string('gateway_customer_id', 255)->nullable();

            // Optional trial window before first billing.
            $table->timestamp('trial_ends_at')->nullable();

            // The current billing cycle window.
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();

            // Grace window after a failed renewal before access is revoked.
            // Phase 1: populated by webhook handler (Phase 3).
            $table->timestamp('grace_period_ends_at')->nullable();

            // Set when user explicitly cancels. Access continues until
            // current_period_end (or ends_at if set manually).
            $table->timestamp('canceled_at')->nullable();

            // The hard cutoff for Designer access after cancel/expiry.
            $table->timestamp('ends_at')->nullable();

            // Arbitrary gateway metadata (receipt data, invoice IDs, etc.).
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index('user_id', 'idx_subscriptions_user_id');
            $table->index('status', 'idx_subscriptions_status');
            $table->index('gateway_subscription_id', 'idx_subscriptions_gateway_sub');
            $table->index('current_period_end', 'idx_subscriptions_period_end');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
