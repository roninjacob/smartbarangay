<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// QR tickets: tinatanggal ang ON UPDATE sa generated_at (MySQL/MariaDB lang).
return new class extends Migration
{
    public function up(): void
    {
        if ($this->usesAutomaticTimestamps()) {
            // Dahil sa explicit na default na walang ON UPDATE, hindi na kusang nagbabago ang unang TIMESTAMP sa
            // MariaDB.
            DB::statement('ALTER TABLE `qr_tickets` MODIFY `generated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
        }
    }

    public function down(): void
    {
        if ($this->usesAutomaticTimestamps()) {
            // Para lang maibalik ang schema: ibinabalik ng rollback ang kilalang bug sa issuance history.
            DB::statement('ALTER TABLE `qr_tickets` MODIFY `generated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
        }
    }

    private function usesAutomaticTimestamps(): bool
    {
        return match (DB::getDriverName()) {
            'mysql', 'mariadb' => true,
            // Walang automatic na ON UPDATE sa SQLite na tatanggalin; doon pa rin tumatakbo ang tests.
            'sqlite' => false,
            default => throw new RuntimeException('QR timestamp repair supports MariaDB/MySQL and isolated SQLite only.'),
        };
    }
};
