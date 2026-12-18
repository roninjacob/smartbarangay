<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dinadagdagan ang audit_logs para sa Activity log: puwedeng walang actor o target ang sign-in at system events (at
 * nawawala ang actor link kapag binura ng cleanup ang account na nag-sign in lang), may category bawat row para sa
 * filter, at may IP address at browser ang security events. Binibigyan ng category ang lumang rows galing sa fixed na
 * listahan ng action names; wala nang ibang binago.
 */
return new class extends Migration
{
    private const SETTINGS_KINDS = ['service', 'schedule', 'requirement', 'document_configuration', 'official_template',
        'sitio', 'schedule_closure', 'schedule_open_day', 'office_hour', 'barangay_setting'];

    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            // Puwedeng burahin ng unverified cleanup ang account na nag-sign in lang; naiiwan ang sign-in rows nito,
            // wala lang link.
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
        // Hindi kaya ng lumang columns ang event na walang actor (bigong sign-in); mag-backup muna bago mag-rollback.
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
