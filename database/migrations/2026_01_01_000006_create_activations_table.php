<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained()->cascadeOnDelete();
            $table->text('site_url');
            $table->char('site_url_hash', 64);
            $table->string('site_name')->nullable();
            $table->char('activation_token_hash', 64);
            $table->string('status', 16)->default('active')->index(); // active, deactivated, removed, blocked
            $table->string('environment', 16)->default('production');
            $table->string('wordpress_version', 32)->nullable();
            $table->string('plugin_version', 32)->nullable();
            $table->string('php_version', 32)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('activated_at');
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['license_id', 'site_url_hash']);
            $table->index(['license_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activations');
    }
};
