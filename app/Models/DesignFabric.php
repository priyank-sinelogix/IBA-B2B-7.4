<?php

namespace App\Models;

use App\Models\Concerns\HasDesignVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class DesignFabric extends Model
{
    use HasDesignVisibility;

    const AVAILABILITY = [
        'in_stock' => 'In Stock',
        'limited' => 'Limited Stock',
        'made_to_order' => 'Made to Order',
        'out_of_stock' => 'Out of Stock',
    ];

    const STRETCH = ['none' => 'No stretch', 'two_way' => '2-way stretch', 'four_way' => '4-way stretch'];

    // Filter key => [label, min GSM, max GSM (null = no upper bound)]
    const GSM_RANGES = [
        'below_100' => ['Below 100', 0, 99],
        '100_150' => ['100 – 150', 100, 150],
        '151_200' => ['151 – 200', 151, 200],
        '201_250' => ['201 – 250', 201, 250],
        '251_300' => ['251 – 300', 251, 300],
        'above_300' => ['Above 300', 301, null],
    ];

    // Filter label => words that count as that fibre inside the free-text composition.
    const COMPOSITION_FILTERS = [
        'Cotton' => ['cotton'],
        'Polyester' => ['polyester', 'poly '],
        'Viscose / Rayon' => ['viscose', 'rayon'],
        'Linen' => ['linen'],
        'Nylon' => ['nylon', 'polyamide'],
        'Spandex / Elastane' => ['spandex', 'elastane', 'lycra'],
        'Silk' => ['silk'],
        'Wool' => ['wool'],
        'Modal' => ['modal'],
    ];

    protected $fillable = [
        'code', 'name', 'category_id', 'composition', 'gsm', 'width', 'stretch', 'garment_categories',
        'availability', 'moq', 'description', 'thumb_path', 'image_path', 'visibility', 'is_active', 'created_by',
    ];

    protected $casts = ['is_active' => 'boolean'];

    protected function companyPivot(): array
    {
        return ['design_fabric_company', 'design_fabric_id'];
    }

    public function category()
    {
        return $this->belongsTo(DesignCategory::class, 'category_id');
    }

    public function colours()
    {
        return $this->hasMany(DesignFabricColour::class, 'design_fabric_id')->orderBy('sort_order')->orderBy('id');
    }

    public function companies()
    {
        return $this->belongsToMany(Company::class, 'design_fabric_company', 'design_fabric_id', 'company_id');
    }

    public function scopeSearch($query, string $term)
    {
        $escaped = static::likeEscape($term);

        return $query->where(function ($w) use ($escaped) {
            $w->where('design_fabrics.code', 'like', $escaped.'%')
                ->orWhere('design_fabrics.name', 'like', '%'.$escaped.'%')
                ->orWhere('design_fabrics.composition', 'like', '%'.$escaped.'%');
        });
    }

    /** Fabrics containing any of the ticked fibres (keys of COMPOSITION_FILTERS). */
    public function scopeComposition($query, array $labels)
    {
        return $query->where(function ($w) use ($labels) {
            foreach ($labels as $label) {
                foreach (self::COMPOSITION_FILTERS[$label] ?? [] as $word) {
                    $w->orWhere('design_fabrics.composition', 'like', '%'.static::likeEscape($word).'%');
                }
            }
        });
    }

    public function scopeGsmRange($query, string $key)
    {
        if (! isset(self::GSM_RANGES[$key])) {
            return $query;
        }
        [, $min, $max] = self::GSM_RANGES[$key];
        $query->where('design_fabrics.gsm', '>=', $min);

        return $max === null ? $query : $query->where('design_fabrics.gsm', '<=', $max);
    }

    public function thumbUrl(): string
    {
        return $this->thumb_path ? Storage::disk('public')->url($this->thumb_path) : static::placeholderUrl();
    }

    public function imageUrl(): string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : $this->thumbUrl();
    }

    public function availabilityLabel(): string
    {
        return self::AVAILABILITY[$this->availability] ?? $this->availability;
    }

    public function stretchLabel(): ?string
    {
        return $this->stretch ? (self::STRETCH[$this->stretch] ?? $this->stretch) : null;
    }

    public function garmentList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->garment_categories))));
    }
}
