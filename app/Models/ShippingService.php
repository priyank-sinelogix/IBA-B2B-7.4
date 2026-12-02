<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ShippingService extends Model
{
    protected $fillable = ['name', 'is_ddp', 'description', 'sort_order', 'is_active'];

    protected $casts = [
        'is_ddp' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function isUsed(): bool
    {
        return DB::table('shipping_rates')->where('service_id', $this->id)->exists();
    }
}
