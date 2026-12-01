<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchasesHistory extends Model
{
    protected $fillable = [
        'shop_item_id',
        'count_items',
        'unit_price',
        'discounted_coins',
        'purchased_time',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'purchased_time' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shopItem(): BelongsTo
    {
        return $this->belongsTo(ShopItem::class);
    }
}
