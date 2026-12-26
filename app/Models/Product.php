<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'description', 'price', 'billing_period',
        'ram_mb', 'disk_mb', 'cpu_percent', 'io_weight', 'backup_limit',
        'database_limit', 'allocation_limit', 'egg_uuid', 'docker_image',
        'startup', 'environment', 'feature_flags', 'allowed_node_ids', 'stock', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'environment' => 'array',
            'feature_flags' => 'array',
            'allowed_node_ids' => 'array',
            'is_active' => 'boolean',
            'stock' => 'integer',
        ];
    }

    public function scopeAvailable($query)
    {
        return $query->where('is_active', true)
            ->where(function ($query): void {
                $query->whereNull('stock')->orWhere('stock', '>', 0);
            });
    }
}
