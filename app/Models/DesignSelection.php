<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class DesignSelection extends Model
{
    protected $fillable = [
        'company_id', 'user_id', 'item_type', 'item_id', 'fabric_colour_id',
        'item_code', 'item_name', 'colour_name', 'design_submission_id',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function submission()
    {
        return $this->belongsTo(DesignSubmission::class, 'design_submission_id');
    }

    public function colour()
    {
        return $this->belongsTo(DesignFabricColour::class, 'fabric_colour_id');
    }

    public function scopeDraftFor($query, int $userId)
    {
        return $query->where('user_id', $userId)->whereNull('design_submission_id');
    }

    public function isPrint(): bool
    {
        return $this->item_type === 'print';
    }

    /**
     * Attaches the live print / fabric model to each selection as the
     * "resolved" relation (null if it has since been deleted) using two
     * queries in total, instead of one per row.
     */
    public static function withResolvedItems(Collection $selections): Collection
    {
        $prints = DesignPrint::whereIn('id', $selections->where('item_type', 'print')->pluck('item_id'))->get()->keyBy('id');
        $fabrics = DesignFabric::whereIn('id', $selections->where('item_type', 'fabric')->pluck('item_id'))->get()->keyBy('id');

        foreach ($selections as $selection) {
            $source = $selection->item_type === 'print' ? $prints : $fabrics;
            $selection->setRelation('resolved', $source->get($selection->item_id));
        }

        return $selections;
    }
}
