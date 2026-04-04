<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    protected $fillable = [
        'user_id',
        'plan',
        'status',
        'gateway',
        'gateway_subscription_id',
        'gateway_customer_id',
        'trial_ends_at',
        'current_period_start',
        'current_period_end',
        'grace_period_ends_at',
        'canceled_at',
        'ends_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at'        => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end'   => 'datetime',
            'grace_period_ends_at' => 'datetime',
            'canceled_at'          => 'datetime',
            'ends_at'              => 'datetime',
            'metadata'             => 'array',
        ];
    }

    public function user()
    {
        return $this->belongsTo(\App\User::class);
    }

    /**
     * Whether this subscription will auto-renew.
     * Returns false for manually canceled subscriptions.
     * Phase 3 will refine this with gateway-side status checks.
     */
    public function willRenew(): bool
    {
        return in_array($this->status, ['active', 'trial', 'past_due'])
            && $this->canceled_at === null;
    }
}
