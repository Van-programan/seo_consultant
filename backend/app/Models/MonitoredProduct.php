<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonitoredProduct extends Model
{
    protected $table = 'monitored_products';

    protected $fillable = [
        'product_id',
        'name',
        'marketplace',
        'search_query',
        'product_url',
        'current_position',
        'last_check_at',
    ];

    protected $casts = [
        'current_position' => 'integer',
        'last_check_at' => 'datetime',
    ];

    public function history(): HasMany
    {
        return $this->hasMany(ProductPositionHistory::class);
    }
}
