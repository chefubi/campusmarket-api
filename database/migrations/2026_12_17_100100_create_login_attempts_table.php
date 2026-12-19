<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Chapter 3: one row per login try (success or failure). It is what "counts the attempts".
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_attempts', function (Blueprint $table) {
            $table->id();
            $table->char('email_hash', 64);                                   // keyed hash: the raw email is not stored
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();   // null if the email does not exist
            $table->string('ip', 45);
            $table->string('user_agent', 255)->nullable();
            $table->boolean('successful')->default(false);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['email_hash', 'ip', 'created_at']);
            $table->index(['ip', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_attempts');
    }
};
