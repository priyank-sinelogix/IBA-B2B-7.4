<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DesignSubmission extends Model
{
    const STATUSES = [
        'submitted' => 'Submitted',
        'in_review' => 'In Review',
        'sampling_requested' => 'Sampling Requested',
        'closed' => 'Closed',
    ];

    const STATUS_BADGES = [
        'submitted' => 'badge-pending',
        'in_review' => 'badge-info',
        'sampling_requested' => 'badge-pca',
        'closed' => 'badge-approved',
    ];

    protected $fillable = ['company_id', 'user_id', 'reference', 'message', 'status', 'admin_notes', 'sample_request_id'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function selections()
    {
        return $this->hasMany(DesignSelection::class, 'design_submission_id')->orderBy('item_type')->orderBy('id');
    }

    public function sampleRequest()
    {
        return $this->belongsTo(SampleRequest::class);
    }

    /**
     * Values for a new Sample Request built from this shortlist, so the chosen
     * print / fabric / colour codes carry over without retyping. The three
     * "preference" columns are 255 chars, so long lists are cut with a pointer
     * to the full list (which the IBA team also sees on the linked submission).
     */
    public function sampleRequestPrefill(): array
    {
        $prints = $this->selections->where('item_type', 'print')->pluck('item_code')->unique()->values();
        $fabrics = $this->selections->where('item_type', 'fabric');

        $fabricText = $fabrics->map(function ($s) {
            return trim($s->item_name.' ('.$s->item_code.')');
        })->unique()->implode(', ');
        $colourText = $fabrics->filter(function ($s) {
            return $s->colour_name;
        })->map(function ($s) {
            return $s->colour_name.' ('.$s->item_code.')';
        })->unique()->implode(', ');

        $lines = ['Selected from the Design Library ('.$this->reference.'):'];
        if ($prints->isNotEmpty()) {
            $lines[] = 'Prints: '.$prints->implode(', ');
        }
        if ($fabricText !== '') {
            $lines[] = 'Fabrics: '.$fabricText;
        }
        if ($colourText !== '') {
            $lines[] = 'Colours: '.$colourText;
        }
        if ($this->message) {
            $lines[] = '';
            $lines[] = $this->message;
        }

        return [
            'print_preference' => static::fit($prints->implode(', ')),
            'fabric_preference' => static::fit($fabricText),
            'colour_preference' => static::fit($colourText),
            'description' => mb_substr(implode("\n", $lines), 0, 2000),
        ];
    }

    private static function fit(string $text): ?string
    {
        if ($text === '') {
            return null;
        }

        return mb_strlen($text) <= 255 ? $text : rtrim(mb_substr($text, 0, 225), ', ').' … (see description)';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadge(): string
    {
        return self::STATUS_BADGES[$this->status] ?? 'badge-info';
    }
}
