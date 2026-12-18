<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Table qr_tickets: isang QR ticket bawat request (opaque na qr_payload).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('ticket_code', 64)->unique();
            // Opaque na identifier lang ang naka-save, walang profile data ng resident.
            $table->uuid('qr_payload')->unique();
            $table->timestamp('generated_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_tickets');
    }
};
