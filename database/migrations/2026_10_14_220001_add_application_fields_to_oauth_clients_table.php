<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table): void {
            $table->string('slug', 64)->nullable()->unique()->after('name');
            $table->text('description')->nullable()->after('slug');
            $table->string('launch_url')->nullable()->after('description');
            $table->boolean('trusted')->default(false)->after('launch_url');
            $table->string('access', 20)->default('assigned')->after('trusted');
            $table->unsignedSmallInteger('sort')->default(100)->after('access');
        });
    }

    public function down(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table): void {
            $table->dropColumn(['slug', 'description', 'launch_url', 'trusted', 'access', 'sort']);
        });
    }

    public function getConnection(): ?string
    {
        return $this->connection ?? config('passport.connection');
    }
};
