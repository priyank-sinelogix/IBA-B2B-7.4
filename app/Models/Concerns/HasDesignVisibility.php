<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Shared by DesignPrint and DesignFabric: who may see an item.
 *   public     -> every customer
 *   restricted -> only the clients assigned to it
 *   exclusive  -> only the clients assigned to it, flagged as made for them
 * Using models must define companyPivot(): [pivot table, item foreign key].
 */
trait HasDesignVisibility
{
    public static function visibilityOptions(): array
    {
        return [
            'public' => 'All clients',
            'restricted' => 'Restricted — assigned clients only',
            'exclusive' => 'Exclusive — assigned clients only',
        ];
    }

    public function scopeVisibleTo($query, int $companyId)
    {
        $table = $this->getTable();
        [$pivot, $foreignKey] = $this->companyPivot();

        return $query->where("$table.is_active", true)->where(function ($w) use ($table, $pivot, $foreignKey, $companyId) {
            $w->where("$table.visibility", 'public')
                ->orWhereExists(function ($sub) use ($table, $pivot, $foreignKey, $companyId) {
                    $sub->select(DB::raw(1))->from($pivot)
                        ->whereColumn("$pivot.$foreignKey", "$table.id")
                        ->where("$pivot.company_id", $companyId);
                });
        });
    }

    public function isRestricted(): bool
    {
        return $this->visibility !== 'public';
    }

    public static function placeholderUrl(): string
    {
        return 'data:image/svg+xml;utf8,'.rawurlencode(
            '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400"><rect width="400" height="400" fill="#eef0f3"/>'
            .'<text x="200" y="210" font-family="Arial" font-size="22" text-anchor="middle" fill="#9aa3ad">No image</text></svg>'
        );
    }

    /** Escapes LIKE wildcards so a search for "50%" or "A_1" matches literally. */
    protected static function likeEscape(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }
}
