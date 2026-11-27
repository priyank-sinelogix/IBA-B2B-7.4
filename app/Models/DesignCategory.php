<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DesignCategory extends Model
{
    protected $fillable = ['type', 'name', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function prints()
    {
        return $this->hasMany(DesignPrint::class, 'category_id');
    }

    public function fabrics()
    {
        return $this->hasMany(DesignFabric::class, 'category_id');
    }
}
