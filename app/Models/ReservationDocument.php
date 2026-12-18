<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ang ginawang certificate PDF ng isang request (naka-save sa private storage). */
class ReservationDocument extends Model
{
    protected $attributes = ['template_version' => null, 'content_hash' => null];

    protected $fillable = ['service_document_template_id', 'template_revision', 'template_version', 'content_hash', 'template_filename', 'original_filename', 'stored_path', 'mime_type', 'file_size', 'generated_by', 'generated_at', 'printed_by', 'printed_at'];

    protected $hidden = ['stored_path'];

    protected function casts(): array
    {
        return ['file_size' => 'integer', 'generated_at' => 'datetime', 'printed_at' => 'immutable_datetime', 'voided_at' => 'immutable_datetime'];
    }

    /** Query: certificates na unang na-print sa period. Hindi binibilang ulit ang reprint. */
    public function scopePrintedIn(Builder $query, array $period): Builder
    {
        return $query->where('printed_at', '>=', $period['from'])->where('printed_at', '<', $period['until']);
    }

    /** Query: mga na-print na kopya na na-void sa period. */
    public function scopePrintoutsVoidedIn(Builder $query, array $period): Builder
    {
        return $query->whereNotNull('printed_at')->where('voided_at', '>=', $period['from'])->where('voided_at', '<', $period['until']);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ServiceDocumentTemplate::class, 'service_document_template_id');
    }

    public function hasSafePath(): bool
    {
        $extension = $this->mime_type === 'application/pdf' ? 'pdf' : 'docx';

        return (bool) preg_match('#^reservation-documents/'.preg_quote((string) $this->reservation_id, '#').'/[A-Za-z0-9]{40}\\.'.$extension.'$#D', $this->stored_path);
    }
}
