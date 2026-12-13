<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaceBuyDistributionProposal extends Model
{
    protected $table = 'race_buy_distribution_proposals';

    protected $fillable = [
        'created_by',
        'status',
        'proposed_enabled',
        'proposed_bps',
        'proposed_wallets',
        'calldata_config',
        'calldata_enable',
        'multisig_op_id_config',
        'multisig_op_id_enable',
        'submit_tx_hash',
        'execute_tx_hash',
        'approvals_count',
        'approving_signers',
        'executed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'proposed_enabled' => 'bool',
            'proposed_bps' => 'array',
            'proposed_wallets' => 'array',
            'approving_signers' => 'array',
            'executed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
