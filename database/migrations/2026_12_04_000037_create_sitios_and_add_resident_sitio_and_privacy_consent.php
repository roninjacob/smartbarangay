<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prompt 03c (additive only): the admin-managed sitio list, the resident's chosen sitio and the stored
 * privacy consent time. No existing data is deleted or rewritten; typed addresses stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sitios', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });

        Schema::table('resident_profiles', function (Blueprint $table) {
            $table->foreignId('sitio_id')->nullable()->after('address_zone_purok')
                ->constrained('sitios')->restrictOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('privacy_consented_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('privacy_consented_at');
        });

        Schema::table('resident_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sitio_id');
        });

        Schema::dropIfExists('sitios');
    }
};
