<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The roles a person has in an application, sent in the `roles` claim: per person, or the
 * application's default roles for everyone else who may sign in to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_user', function (Blueprint $table): void {
            $table->json('roles')->nullable()->after('user_id');
        });

        Schema::table('oauth_clients', function (Blueprint $table): void {
            $table->json('default_roles')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('client_user', function (Blueprint $table): void {
            $table->dropColumn('roles');
        });

        Schema::table('oauth_clients', function (Blueprint $table): void {
            $table->dropColumn('default_roles');
        });
    }
};
