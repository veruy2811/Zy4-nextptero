<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Support\\Str;

class TopUpRequest extends Model
{
    protected $table = 'topup_requests';

    protected $fillable = [
        'user_id', 'amount', 'status', 'proof_path', 'admin_note',
        'reviewed_by', 'reviewed_at', 'transaction_reference',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $topup): void {
            if (blank($topup->public_id)) {
                $topup->public_id = Str::lower(Str::random(32));
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return ['amount' => 'integer', 'reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
