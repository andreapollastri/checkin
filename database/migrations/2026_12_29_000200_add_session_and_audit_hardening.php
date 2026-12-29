<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Signing an account out everywhere works with any session driver: sessions opened before
     * `sessions_invalidated_at` are closed on their next request (App\Http\Middleware\GuardSession).
     *
     * The audit log becomes tamper-evident: every entry carries a digest of its own content and
     * the hash that chains it to the one before (App\Audit\AuditChain, `php artisan checkin:audit`).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('sessions_invalidated_at')->nullable()->after('suspended_at');
        });

        Schema::table('access_logs', function (Blueprint $table): void {
            $table->char('digest', 64)->nullable()->after('context');
            $table->char('chain', 64)->nullable()->after('digest');
            $table->timestamp('redacted_at')->nullable()->after('chain');
        });
    }

    public function down(): void
    {
        Schema::table('access_logs', function (Blueprint $table): void {
            $table->dropColumn(['digest', 'chain', 'redacted_at']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('sessions_invalidated_at');
        });
    }
};
