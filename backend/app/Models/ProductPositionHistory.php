<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPositionHistory extends Model
{
    protected $table = 'product_position_histories';

    protected $fillable = [
        'monitored_product_id',
        'position',
        'checked_at',
    ];

    protected $casts = [
        'position' => 'integer',
        'checked_at' => 'datetime',
    ];

    public function monitoredProduct(): BelongsTo
    {
        return $this->belongsTo(MonitoredProduct::class);
    }
}
