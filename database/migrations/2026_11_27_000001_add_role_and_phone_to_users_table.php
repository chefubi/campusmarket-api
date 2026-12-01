<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Laravel already creates a "users" table. This migration ADDS two columns to it:
//  - phone: the sensitive field (we will encrypt it in Chapter 4, so we use "text" = lots of room)
//  - role:  member (default) or admin. "Guest" is simply "not logged in".
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('phone')->nullable()->after('email');
            $table->string('role', 20)->default('member')->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'role']);
        });
    }
};
