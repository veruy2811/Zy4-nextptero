<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;

class PterodactylEgg extends Model
{
    protected $fillable = [
        'pterodactyl_id', 'nest_id', 'nest_name', 'uuid', 'name',
        'description', 'docker_image', 'startup', 'config', 'is_available', 'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'config' => 'array',
            'is_available' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }
}
