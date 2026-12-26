<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HostingOrder extends Model
{
    protected $fillable = [
        'uuid', 'user_id', 'product_id', 'allocation_id', 'pterodactyl_server_id',
        'server_identifier', 'server_name', 'amount', 'billing_period', 'status',
        'expires_at', 'provisioning_error', 'metadata', 'product_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'expires_at' => 'datetime',
            'metadata' => 'array',
            'product_snapshot' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(PterodactylAllocation::class, 'allocation_id', 'pterodactyl_id');
    }
}
