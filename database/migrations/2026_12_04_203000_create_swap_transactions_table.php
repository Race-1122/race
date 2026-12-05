<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('swap_transactions')) {
            return;
        }

        Schema::create('swap_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('member_number', 32)->nullable()->index();
            $table->string('wallet_address', 42)->index();
            $table->string('side', 8); // buy | sell
            $table->string('route', 16)->default('internal'); // internal only
            $table->decimal('amount_in', 36, 18)->default(0);
            $table->decimal('amount_out', 36, 18)->nullable();
            $table->decimal('fee_usdt', 36, 18)->nullable();
            $table->decimal('price_usdt_per_race', 36, 18)->nullable();
            $table->string('token_in', 16)->nullable(); // USDT | RACE
            $table->string('token_out', 16)->nullable();
            $table->string('tx_hash', 66)->unique();
            $table->unsignedBigInteger('block_number')->nullable()->index();
            $table->string('status', 24)->default('confirmed')->index(); // pending|confirmed|failed
            $table->string('source', 24)->default('client'); // client|indexer|admin
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['side', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('swap_transactions');
    }
};
