<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D1 Użytkownicy: encja User (docs/spec/03-data-model.md) oraz tabele techniczne
 * tokenów resetu hasła i potwierdzenia e-mail (Z10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 255);
            $table->string('last_name', 255);
            $table->string('email', 255)->unique();
            $table->string('password_hash', 255);
            $table->string('role', 20);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('gdpr_consent_at')->nullable();
            $table->timestampTz('email_verified_at')->nullable();
            $table->timestampTz('anonymized_at')->nullable();
        });

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('.UserRole::sqlList().'))');
        // gdpr_consent_at NOT NULL dla roli Klient (FR-AUTH-01); dla personelu może być pusty (FR-ADM-06).
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_client_consent_check CHECK (role <> '".UserRole::Client->value."' OR gdpr_consent_at IS NOT NULL)");

        // Z10: tokeny resetu hasła (FR-AUTH-12).
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestampTz('created_at')->nullable();
        });

        // Z10: jednorazowe tokeny potwierdzenia adresu e-mail (FR-AUTH-15).
        Schema::create('email_verification_tokens', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_verification_tokens');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
