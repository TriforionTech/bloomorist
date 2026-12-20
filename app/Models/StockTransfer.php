<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransfer extends Model
{
    use HasFactory;

    protected $table = 'bl_stock_transfers_t';

    protected $fillable = [
        'tanggal',
        'source_product_id',
        'target_product_id',
        'quantity',
        'source_unit_cost',
        'target_unit_cost',
        'variance_value',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'source_unit_cost' => 'float',
            'target_unit_cost' => 'float',
            'variance_value' => 'float',
        ];
    }

    public function sourceProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'source_product_id');
    }

    public function targetProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'target_product_id');
    }
}
