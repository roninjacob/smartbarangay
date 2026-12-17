<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('pay_first_before_printing')->default(false);
            $table->string('pay_first_note', 500)->nullable();
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->string('pickup_response', 20)->nullable();
            $table->timestamp('pickup_responded_at')->nullable();
            $table->date('pickup_date')->nullable()->index();
            $table->timestamp('pickup_changed_at')->nullable();
        });

        Schema::table('reservation_documents', function (Blueprint $table) {
            $table->timestamp('printed_at')->nullable();
            $table->foreignId('printed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 100)->nullable();
        });

        // Until now a certificate was generated at the counter and printed right away, so its print day is its generation day.
        DB::table('reservation_documents')->update(['printed_at' => DB::raw('generated_at')]);

        // A voided certificate stays on record, so a request may have several, but only one that is not void.
        if (Schema::hasIndex('reservation_documents', ['reservation_id'], 'unique')) {
            // The foreign key needs an index of its own before the unique one can go.
            Schema::table('reservation_documents', fn (Blueprint $table) => $table->index('reservation_id', 'reservation_documents_reservation_index'));
            Schema::table('reservation_documents', fn (Blueprint $table) => $table->dropUnique(['reservation_id']));
        } else {
            $this->voidOlderCopies();
        }
        Schema::table('reservation_documents', function (Blueprint $table) {
            $table->unsignedBigInteger('valid_reservation_id')->nullable()
                ->virtualAs('CASE WHEN voided_at IS NULL THEN reservation_id ELSE NULL END');
            $table->unique('valid_reservation_id', 'reservation_documents_one_valid_unique');
        });
    }

    /** Only after a rollback that had to keep void copies: the newest certificate of a request is the one in use. */
    private function voidOlderCopies(): void
    {
        $newest = DB::table('reservation_documents')->groupBy('reservation_id')->selectRaw('MAX(id) AS id')->pluck('id');
        DB::table('reservation_documents')->whereNotIn('id', $newest)->update(['voided_at' => DB::raw('generated_at'), 'void_reason' => 'Replaced']);
    }

    public function down(): void
    {
        Schema::table('reservation_documents', function (Blueprint $table) {
            $table->dropUnique('reservation_documents_one_valid_unique');
            $table->dropColumn('valid_reservation_id');
        });
        // Certificates are never deleted: the old rule returns only where no request has a void copy besides its valid one.
        if (! DB::table('reservation_documents')->groupBy('reservation_id')->havingRaw('COUNT(*) > 1')->exists()) {
            Schema::table('reservation_documents', fn (Blueprint $table) => $table->unique('reservation_id'));
            Schema::table('reservation_documents', fn (Blueprint $table) => $table->dropIndex('reservation_documents_reservation_index'));
        }
        Schema::table('reservation_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('printed_by');
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['printed_at', 'voided_at', 'void_reason']);
        });
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex(['pickup_date']);
            $table->dropColumn(['pickup_response', 'pickup_responded_at', 'pickup_date', 'pickup_changed_at']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['pay_first_before_printing', 'pay_first_note']));
    }
};
