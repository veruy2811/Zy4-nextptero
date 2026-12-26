<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HostingOrderRenewal extends Model
{
    protected $fillable = [
        'hosting_order_id', 'idempotency_key', 'amount', 'previous_expires_at',
        'new_expires_at', 'status', 'failure_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'previous_expires_at' => 'datetime',
            'new_expires_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(HostingOrder::class, 'hosting_order_id');
    }
}
