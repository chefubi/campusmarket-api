<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Chapter 6: last line of defence. Even if a bug let two requests through, the database refuses a
// second "payment" (or second "sale") row for the same order. Deposits have no order: NULLs do not clash.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->unique(['order_id', 'type'], 'wallet_tx_order_type_unique');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->dropUnique('wallet_tx_order_type_unique');
        });
    }
};
