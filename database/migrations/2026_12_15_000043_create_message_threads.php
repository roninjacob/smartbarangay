<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tables message_threads at messages para sa messages ng office at resident.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_threads', function (Blueprint $table) {
            $table->id();
            // "reservation:12" o "residency:5": isang thread bawat request at isa bawat resident.
            $table->string('thread_key', 40)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained('reservations')->restrictOnDelete();
            // Message ids, hindi foreign keys: nakaturo na ang messages sa thread nila.
            $table->unsignedBigInteger('last_message_id')->default(0)->index();
            $table->boolean('last_from_office')->default(false);
            $table->dateTime('last_message_at')->nullable();
            $table->unsignedBigInteger('resident_read_id')->default(0);
            $table->unsignedBigInteger('office_read_id')->default(0);
            $table->unsignedBigInteger('office_handled_id')->default(0);
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_thread_id')->constrained('message_threads')->restrictOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->boolean('from_office');
            $table->text('body');
            $table->dateTime('sent_at');
            $table->index(['message_thread_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('message_threads');
    }
};
