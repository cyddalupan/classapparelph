<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrototypePayment extends Model
{
    protected $fillable = [
        'prototype_sale_id',
        'payment_type',
        'amount',
        'payment_method',
        'payment_account_id',
        'reference_number',
        'screenshot_path',
        'payment_status',
        'verified_by',
        'verified_at',
        'reject_requested_by',
        'reject_requested_at',
        'edit_requested_by',
        'edit_requested_at',
        'edit_original_status',
        'pending_reference_number',
        'pending_payment_date',
        'pending_amount',
        'payment_date',
        'notes',
    ];

    public function sale()
    {
        return $this->belongsTo(PrototypeSale::class, 'prototype_sale_id');
    }

    /**
     * Kapag may nabago sa payment, i-clear ang cached na Pending Balance card ng
     * may-ari ng sale — para agad nawawala ang reminder pagka-verify ng bayad
     * (Andrew 2026-11-14). Read-only ito sa data; cache invalidation lang.
     */
    protected static function booted()
    {
        $forget = function ($payment) {
            try {
                $agentId = \App\Models\PrototypeSale::where('id', $payment->prototype_sale_id)->value('sales_agent_id');
                if ($agentId) {
                    \Illuminate\Support\Facades\Cache::forget('pending_balance:' . $agentId);
                }
            } catch (\Throwable $e) {
                // Huwag ipa-crash ang payment flow dahil lang sa cache.
            }
        };

        static::saved($forget);
        static::deleted($forget);
    }

    public function paymentAccount()
    {
        return $this->belongsTo(PaymentAccount::class, 'payment_account_id');
    }

    public function isVerified()
    {
        return in_array($this->payment_status, ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified']);
    }

    public function scopePending($query)
    {
        return $query->where('payment_status', 'pending');
    }

    public function scopeVerified($query)
    {
        return $query->whereIn('payment_status', ['verified', 'down_payment_verified', 'additional_payment_verified', 'full_payment_verified']);
    }
}
