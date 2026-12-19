<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Chapter 3: temporary blocks. A block ends by itself (blocked_until) or when an admin releases it.
// It is never permanent: otherwise an attacker could lock every account on purpose.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_lockouts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);                       // email_ip | ip
            $table->string('identifier', 64);                 // hash(email|ip) or the ip itself
            $table->string('ip', 45);
            $table->char('email_hash', 64)->nullable();
            $table->string('reason', 120);
            $table->unsignedInteger('failed_count');
            $table->timestamp('blocked_until');
            $table->timestamp('released_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['type', 'identifier', 'blocked_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_lockouts');
    }
};
