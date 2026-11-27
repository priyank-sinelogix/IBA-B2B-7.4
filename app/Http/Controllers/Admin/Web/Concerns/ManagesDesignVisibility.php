<?php

namespace App\Http\Controllers\Admin\Web\Concerns;

use App\Services\DesignImageException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Visibility + client-assignment handling shared by the admin print and fabric forms.
 */
trait ManagesDesignVisibility
{
    protected function visibilityRules(): array
    {
        return [
            'visibility' => 'required|in:public,restricted,exclusive',
            'company_ids' => 'nullable|array',
            'company_ids.*' => 'integer|exists:companies,id',
        ];
    }

    /** A restricted/exclusive item with nobody assigned would be invisible to every customer — refuse that. */
    protected function assertClientsAssigned(array $data): void
    {
        if (($data['visibility'] ?? 'public') !== 'public' && empty($data['company_ids'])) {
            throw ValidationException::withMessages([
                'company_ids' => 'Select at least one client — a restricted or exclusive item is only visible to the clients assigned to it.',
            ]);
        }
    }

    /**
     * Saves the assignment. Assignments are kept (not wiped) when an item is
     * switched back to public, so flipping visibility is non-destructive.
     */
    protected function syncAssignedClients(Model $item, array $data): void
    {
        if (($data['visibility'] ?? 'public') !== 'public') {
            $item->companies()->sync($data['company_ids'] ?? []);
        }
    }

    /** Runs an image operation, turning a processing failure into a form error on $field. */
    protected function imageOrFail(string $field, callable $work)
    {
        try {
            return $work();
        } catch (DesignImageException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    protected function imageRule(bool $required): string
    {
        return ($required ? 'required' : 'nullable').'|file|mimes:jpeg,jpg,png,webp,gif|max:40960';
    }

    protected function extensionOf(UploadedFile $file): string
    {
        return strtolower($file->getClientOriginalExtension() ?: 'jpg');
    }
}
