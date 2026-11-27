<?php

namespace App\Models;

use App\Models\Concerns\HasDesignVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class DesignPrint extends Model
{
    use HasDesignVisibility;

    const SCALES = ['small' => 'Small', 'medium' => 'Medium', 'large' => 'Large'];

    // Colour family => swatch colour used by the filter dots and admin form.
    const COLOUR_FAMILIES = [
        'Red' => '#d93a3a', 'Pink' => '#ee86a6', 'Orange' => '#f59a3a', 'Yellow' => '#f2cf3a',
        'Green' => '#3aa655', 'Blue' => '#3a6fd9', 'Purple' => '#8a4fd0', 'Brown' => '#8b5a3a',
        'Black & White' => '#222222', 'Neutral' => '#b9b1a6',
    ];

    protected $fillable = [
        'code', 'name', 'category_id', 'colour_family', 'print_scale', 'tags',
        'thumb_path', 'preview_path', 'original_path', 'visibility', 'is_active', 'created_by',
    ];

    protected $casts = ['is_active' => 'boolean'];

    protected function companyPivot(): array
    {
        return ['design_print_company', 'design_print_id'];
    }

    public function category()
    {
        return $this->belongsTo(DesignCategory::class, 'category_id');
    }

    public function companies()
    {
        return $this->belongsToMany(Company::class, 'design_print_company', 'design_print_id', 'company_id');
    }

    public function scopeSearch($query, string $term)
    {
        $escaped = static::likeEscape($term);

        return $query->where(function ($w) use ($escaped) {
            $w->where('design_prints.code', 'like', $escaped.'%')
                ->orWhere('design_prints.name', 'like', '%'.$escaped.'%')
                ->orWhere('design_prints.tags', 'like', '%'.$escaped.'%');
        });
    }

    public function thumbUrl(): string
    {
        return $this->thumb_path ? Storage::disk('public')->url($this->thumb_path) : static::placeholderUrl();
    }

    public function previewUrl(): string
    {
        return $this->preview_path ? Storage::disk('public')->url($this->preview_path) : $this->thumbUrl();
    }

    public function tagList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->tags))));
    }

    public function displayName(): string
    {
        return $this->name ?: $this->code;
    }
}
