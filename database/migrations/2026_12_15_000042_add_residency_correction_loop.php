<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Residency reviews: fields_to_fix at profile_snapshot; table residency_resubmissions.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('residency_reviews', function (Blueprint $table) {
            // Ano ang pinapaayos ng office, at ang profile nung nagdesisyon (para sa "What changed").
            $table->json('fields_to_fix')->nullable();
            $table->json('profile_snapshot')->nullable();
        });

        Schema::create('residency_resubmissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('residency_review_id')->nullable()->constrained('residency_reviews')->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('note', 500)->nullable();
            $table->dateTime('submitted_at');
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('residency_resubmissions');
        Schema::table('residency_reviews', fn (Blueprint $table) => $table->dropColumn(['fields_to_fix', 'profile_snapshot']));
    }
};
