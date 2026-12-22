<?php

namespace Modules\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class JournalEntryAttachment extends Model
{
    protected $table = 'journal_entry_attachments';

    protected $fillable = [
        'journal_entry_id',
        'type',
        'title',
        'file_path',
        'original_name',
        'mime_type',
        'file_size',
        'external_url',
        'uploaded_by',
    ];

    protected $casts = [
        'journal_entry_id' => 'integer',
        'file_size' => 'integer',
        'uploaded_by' => 'integer',
    ];

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isLink(): bool
    {
        return $this->type === 'link';
    }

    public function getUrlAttribute(): ?string
    {
        if ($this->isLink()) {
            return $this->external_url;
        }

        return $this->file_path ? Storage::disk('public')->url($this->file_path) : null;
    }

    public function getDisplayNameAttribute(): string
    {
        if ($this->title) {
            return $this->title;
        }

        if ($this->original_name) {
            return $this->original_name;
        }

        return $this->external_url ?: __('Attachment');
    }

    public function getFormattedSizeAttribute(): ?string
    {
        if (! $this->file_size) {
            return null;
        }

        $bytes = $this->file_size;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }

        return $bytes . ' B';
    }

    public function getIconClassAttribute(): string
    {
        if ($this->isLink()) {
            return 'bx-link-external text-info';
        }

        $mime = strtolower((string) $this->mime_type);
        $ext = strtolower(pathinfo((string) $this->original_name, PATHINFO_EXTENSION));

        if ($ext === 'pdf' || str_contains($mime, 'pdf')) {
            return 'bxs-file-pdf text-danger';
        }
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'], true) || str_starts_with($mime, 'image/')) {
            return 'bxs-image text-success';
        }
        if (in_array($ext, ['xls', 'xlsx', 'csv'], true) || str_contains($mime, 'spreadsheet') || str_contains($mime, 'excel')) {
            return 'bxs-spreadsheet text-success';
        }
        if (in_array($ext, ['doc', 'docx'], true) || str_contains($mime, 'word')) {
            return 'bxs-file-doc text-primary';
        }
        if (in_array($ext, ['zip', 'rar', '7z'], true)) {
            return 'bxs-file-archive text-warning';
        }

        return 'bxs-file text-secondary';
    }
}
