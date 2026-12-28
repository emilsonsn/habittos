<?php

namespace App\Services;

use App\Enums\Permission;
use App\Models\Workspace;
use Illuminate\Support\Facades\Gate;

class DeleteEntry
{
    public function handle(Workspace $workspace, int $entryId): void
    {
        abort_unless($workspace->members()->whereKey(auth()->id())->exists(), 404);
        Gate::authorize(Permission::FinanceDelete->value, $workspace);
        $entry = $workspace->entries()->findOrFail($entryId);
        abort_if($entry->creditCardPayment()->exists(), 403);
        $entry->delete();
    }
}
