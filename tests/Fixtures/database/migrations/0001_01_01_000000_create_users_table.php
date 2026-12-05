<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Studeo\Identity\Support\UserKey;

return new class extends Migration
{
    public function up(): void
    {
        $uses = class_uses_recursive(UserKey::model());

        Schema::create('users', function (Blueprint $table) use ($uses): void {
            match (true) {
                in_array(HasUuids::class, $uses, true) => $table->uuid('id')->primary(),
                in_array(HasUlids::class, $uses, true) => $table->ulid('id')->primary(),
                default => $table->id(),
            };
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
