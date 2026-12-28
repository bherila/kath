<?php

use BWH\Auth\Database\OAuthIdentityColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        // Adds oauth_provider and oauth_subject, unique together and compared exactly.
        OAuthIdentityColumns::ensure('users');
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
