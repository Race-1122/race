<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SwapTransaction extends Model
{

    public const SIDE_BUY = 'buy';

    public const SIDE_SELL = 'sell';

    public const ROUTE_INTERNAL = 'internal';

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_FAILED = 'failed';

    /**
     * @var list<string>
     */

    protected $fillable = [
        'user_id',
        'member_number',
        'wallet_address',
        'side',
        'route',
        'amount_in',
        'amount_out',
        'fee_usdt',
        'price_usdt_per_race',
        'token_in',
        'token_out',
        'tx_hash',
        'block_number',
        'status',
        'source',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'amount_in' => 'decimal:18',
            'amount_out' => 'decimal:18',
            'fee_usdt' => 'decimal:18',
            'price_usdt_per_race' => 'decimal:18',
            'block_number' => 'integer',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
