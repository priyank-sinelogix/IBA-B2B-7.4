<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ShippingCountry extends Model
{
    protected $fillable = ['name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** True when any version (draft, live or history) still holds rates for it. */
    public function isUsed(): bool
    {
        return DB::table('shipping_rates')->where('country_id', $this->id)->exists();
    }
}
