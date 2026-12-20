<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Chapter 6: an operation that must happen once (payment) remembers the client's key.
// Sending the same key again does NOT pay again: the server answers with the result of the first call.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64);                       // chosen by the client (a random UUID)
            $table->string('route', 120);                    // example: orders.pay:17  (a key cannot be reused elsewhere)
            $table->unsignedSmallInteger('status_code');
            $table->json('response');                        // small: ids only, never secrets
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'key']);              // the database itself refuses a second use
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
