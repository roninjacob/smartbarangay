<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Table barangay_settings: key/value settings ng barangay.
return new class extends Migration
{
    /** Values para sa buong barangay na sine-set ni admin (pangalan ng Punong Barangay at Secretary). */
    public function up(): void
    {
        Schema::create('barangay_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('value', 120)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barangay_settings');
    }
};
