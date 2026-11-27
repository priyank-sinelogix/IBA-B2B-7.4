<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DesignFabricColour extends Model
{
    public $timestamps = false;

    protected $fillable = ['design_fabric_id', 'name', 'hex', 'sort_order'];

    public function fabric()
    {
        return $this->belongsTo(DesignFabric::class, 'design_fabric_id');
    }
}
