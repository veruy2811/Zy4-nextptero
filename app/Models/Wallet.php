<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class Wallet extends Model
{
    protected $fillable = ['user_id', 'balance', 'lifetime_topups', 'lifetime_spent'];

    protected function casts(): array
    {
        return ['balance' => 'integer', 'lifetime_topups' => 'integer', 'lifetime_spent' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
