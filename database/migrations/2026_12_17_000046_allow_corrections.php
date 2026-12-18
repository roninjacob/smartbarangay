<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Puwedeng i-void ang maling bayad, palitan ang maling file at ibalik ang request sa resident. Walang binubura. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('correction_requested_at')->nullable();
            $table->timestamp('corrected_at')->nullable();
        });

        Schema::table('reservation_attachments', fn (Blueprint $table) => $table->timestamp('replaced_at')->nullable());

        Schema::table('reservation_payments', function (Blueprint $table) {
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason', 500)->nullable();
            // Kailangan muna ng sariling index ang foreign key bago matanggal ang unique.
            $table->index('reservation_id', 'reservation_payments_reservation_index');
        });
        Schema::table('reservation_payments', fn (Blueprint $table) => $table->dropUnique(['reservation_id']));
        // Puwedeng marami ang bayad ng request sa record, pero isa lang ang hindi void.
        Schema::table('reservation_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('valid_reservation_id')->nullable()
                ->virtualAs('CASE WHEN voided_at IS NULL THEN reservation_id ELSE NULL END');
            $table->unique('valid_reservation_id', 'reservation_payments_one_valid_unique');
        });
    }

    public function down(): void
    {
        // Kung walang marka, mabibilang ulit bilang nakolekta ang void na bayad, at mukhang current ang napalitang
        // file.
        if (DB::table('reservation_payments')->whereNotNull('voided_at')->exists() || DB::table('reservation_attachments')->whereNotNull('replaced_at')->exists()) {
            throw new RuntimeException('Void payments or replaced files are on record, so this migration cannot be rolled back. Nothing was changed.');
        }
        Schema::table('reservation_payments', function (Blueprint $table) {
            $table->dropUnique('reservation_payments_one_valid_unique');
            $table->dropColumn('valid_reservation_id');
        });
        Schema::table('reservation_payments', fn (Blueprint $table) => $table->unique('reservation_id'));
        Schema::table('reservation_payments', function (Blueprint $table) {
            $table->dropIndex('reservation_payments_reservation_index');
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['voided_at', 'void_reason']);
        });
        Schema::table('reservation_attachments', fn (Blueprint $table) => $table->dropColumn('replaced_at'));
        Schema::table('reservations', fn (Blueprint $table) => $table->dropColumn(['correction_requested_at', 'corrected_at']));
    }
};
