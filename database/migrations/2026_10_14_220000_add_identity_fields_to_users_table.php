<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('uuid')->nullable()->unique()->after('id');
            $table->string('role', 20)->default('user')->after('email');
            $table->string('username', 64)->nullable()->unique()->after('role');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->timestamp('suspended_at')->nullable()->after('last_login_at');
        });

        DB::table('users')->whereNull('uuid')->orderBy('id')->each(function (object $user): void {
            DB::table('users')->where('id', $user->id)->update(['uuid' => (string) Str::uuid()]);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['uuid', 'role', 'username', 'last_login_at', 'suspended_at']);
        });
    }
};
