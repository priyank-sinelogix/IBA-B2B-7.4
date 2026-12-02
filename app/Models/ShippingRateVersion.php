<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingRateVersion extends Model
{
    const DRAFT = 'draft';
    const PUBLISHED = 'published';

    protected $fillable = [
        'version_no', 'status', 'effective_date', 'notes', 'source_file', 'import_report',
        'pdf_path', 'pdf_generated_at', 'published_at', 'created_by', 'published_by',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'published_at' => 'datetime',
        'pdf_generated_at' => 'datetime',
        'import_report' => 'array',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function publisher()
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    /** The chart customers see right now: newest published version whose effective date has arrived. */
    public static function live(): ?self
    {
        return static::where('status', self::PUBLISHED)
            ->whereDate('effective_date', '<=', today())
            ->orderByDesc('effective_date')
            ->orderByDesc('version_no')
            ->first();
    }

    public static function draft(): ?self
    {
        return static::where('status', self::DRAFT)->orderByDesc('id')->first();
    }

    /** Published versions that are not live yet (effective date in the future). */
    public static function scheduled()
    {
        return static::where('status', self::PUBLISHED)
            ->whereDate('effective_date', '>', today())
            ->orderBy('effective_date')
            ->get();
    }

    public function label(): string
    {
        return 'Version '.$this->version_no;
    }
}
