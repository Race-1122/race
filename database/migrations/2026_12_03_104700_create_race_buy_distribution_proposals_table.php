<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Website workflow tracking only — on-chain RaceSwapController config is source of truth.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('race_buy_distribution_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('draft'); // draft|submitted|executed|cancelled
            $table->boolean('proposed_enabled')->default(false);
            $table->json('proposed_bps'); // [6] ints
            $table->json('proposed_wallets'); // [6] addresses, [0]=0x0
            $table->text('calldata_config')->nullable();
            $table->text('calldata_enable')->nullable();
            $table->string('multisig_op_id_config', 78)->nullable();
            $table->string('multisig_op_id_enable', 78)->nullable();
            $table->string('submit_tx_hash', 66)->nullable();
            $table->string('execute_tx_hash', 66)->nullable();
            $table->unsignedTinyInteger('approvals_count')->default(0);
            $table->json('approving_signers')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_buy_distribution_proposals');
    }
};
