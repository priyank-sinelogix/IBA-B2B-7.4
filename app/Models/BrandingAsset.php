<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BrandingAsset extends Model
{
    protected $fillable = [
        'company_id', 'category', 'name', 'applicable_to', 'status', 'submitted_by', 'submitted_at',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];

    public const CATEGORIES = [
        'main_label' => 'Main Label',
        'wash_care_label' => 'Wash Care Label',
        'size_label' => 'Size Label',
        'hang_tag' => 'Hang Tag',
        'packaging_bag' => 'Packaging Bag',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function versions()
    {
        return $this->hasMany(BrandingAssetVersion::class)->orderBy('version_no');
    }

    public function latestVersion()
    {
        return $this->hasOne(BrandingAssetVersion::class)->latestOfMany('version_no');
    }

    public function comments()
    {
        return $this->hasMany(BrandingAssetComment::class)->latest();
    }

    public function submittedBy()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    // Mirrors Sample's turn-based unread tracking: "unread" means the LAST
    // word on this asset belongs to the other side, and stays flagged until
    // this side posts their own reply (see App\Models\Sample for details).
    public function unreadAdminComments()
    {
        return $this->hasMany(BrandingAssetComment::class)
            ->whereHas('user', function ($uq) {
                $uq->whereIn('role', ['admin', 'super_admin']);
            })
            ->where('branding_asset_comments.id', function ($q) {
                $q->selectRaw('MAX(id)')
                    ->from('branding_asset_comments as bac2')
                    ->whereColumn('bac2.branding_asset_id', 'branding_asset_comments.branding_asset_id');
            });
    }

    public function unreadClientComments()
    {
        return $this->hasMany(BrandingAssetComment::class)
            ->whereHas('user', function ($uq) {
                $uq->where('role', 'customer');
            })
            ->where('branding_asset_comments.id', function ($q) {
                $q->selectRaw('MAX(id)')
                    ->from('branding_asset_comments as bac2')
                    ->whereColumn('bac2.branding_asset_id', 'branding_asset_comments.branding_asset_id');
            });
    }

    public function scopeHasUnreadAdminComment($query)
    {
        return $query->whereHas('unreadAdminComments');
    }

    public function scopeHasUnreadClientComment($query)
    {
        return $query->whereHas('unreadClientComments');
    }
}
