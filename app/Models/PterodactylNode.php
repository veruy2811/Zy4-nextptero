<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PterodactylNode extends Model
{
    protected $fillable = [
        'pterodactyl_id', 'name', 'fqdn', 'scheme', 'location_id',
        'memory_mb', 'disk_mb', 'external_used_memory_mb', 'external_used_disk_mb',
        'external_usage_synced_at', 'priority', 'maintenance_mode', 'is_available', 'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'memory_mb' => 'integer',
            'disk_mb' => 'integer',
            'external_used_memory_mb' => 'integer',
            'external_used_disk_mb' => 'integer',
            'external_usage_synced_at' => 'datetime',
            'priority' => 'integer',
            'maintenance_mode' => 'boolean',
            'is_available' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }
}
