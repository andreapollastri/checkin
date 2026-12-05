<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brute-force protection: accounts locked after too many failed sign-ins from anywhere, and
 * addresses blocked after too many from one place. Each lock lasts longer than the one before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_blocks', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 16);
            $table->string('value');
            $table->unsignedSmallInteger('level')->default(1);
            $table->unsignedInteger('failures')->default(0);
            $table->timestamp('blocked_until')->index();
            $table->timestamps();

            $table->unique(['kind', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_blocks');
    }
};
