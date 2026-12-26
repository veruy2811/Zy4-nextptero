<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PterodactylAllocation extends Model
{
    protected $fillable = [
        'pterodactyl_id', 'node_pterodactyl_id', 'ip', 'alias', 'port',
        'is_assigned', 'is_available', 'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'is_assigned' => 'boolean',
            'is_available' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }
}
