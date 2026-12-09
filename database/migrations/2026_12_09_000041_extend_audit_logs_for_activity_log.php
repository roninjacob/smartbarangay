<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Activity log (06G): sign-in and system events can have no actor or no target (and lose the actor link when
 * unverified cleanup removes an account that only signed in), each row gets a category for
 * filtering, and security events keep the IP address and browser. Existing rows get a category from a fixed
 * list of the action names written before this migration; nothing else in them changes.
 */
return new class extends Migration
{
    private const SETTINGS_KINDS = ['service', 'schedule', 'requirement', 'document_configuration', 'official_template',
        'sitio', 'schedule_closure', 'schedule_open_day', 'office_hour', 'barangay_setting'];

    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            // Unverified cleanup may remove an account that only signed in; its sign-in rows stay, without the link.
            $table->dropForeign(['user_id']);
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedBigInteger('target_id')->nullable()->change();
            $table->string('category', 32)->default('system');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->index('created_at');
            $table->index(['category', 'created_at']);
        });

        $settings = ['synced_office_hours_sessions'];
        foreach (['created', 'updated', 'deleted'] as $operation) {
            foreach (self::SETTINGS_KINDS as $kind) {
                $settings[] = $operation.'_'.$kind;
            }
        }
        DB::table('audit_logs')->whereIn('action', $settings)->update(['category' => 'settings']);
        DB::table('audit_logs')->whereIn('action', ['created_resident_account', 'updated_resident_account',
            'deleted_resident_account', 'residency_profile_changed'])->update(['category' => 'accounts']);
    }

    public function down(): void
    {
        // The old columns cannot hold an event without an actor (failed sign-ins); take a backup before rolling back.
        DB::table('audit_logs')->whereNull('user_id')->delete();
        DB::table('audit_logs')->whereNull('target_id')->update(['target_id' => 0]);
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['category', 'created_at']);
            $table->dropIndex(['created_at']);
            $table->dropColumn(['category', 'ip_address', 'user_agent']);
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
            $table->unsignedBigInteger('target_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }
};
