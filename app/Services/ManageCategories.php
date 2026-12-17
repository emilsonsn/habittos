<?php

namespace App\Services;

use App\Enums\EntryType;
use App\Enums\Permission;
use App\Models\Category;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ManageCategories
{
    private function authorize(Workspace $workspace): void
    {
        abort_unless(auth()->check(), 401);
        abort_unless($workspace->members()->whereKey(auth()->id())->exists(), 404);
        Gate::authorize(Permission::BudgetManage->value, $workspace);
    }

    /** Cria uma categoria ou renomeia uma existente. O tipo só é definido na criação. */
    public function save(Workspace $workspace, array $input, ?int $id = null): Category
    {
        $this->authorize($workspace);

        return DB::transaction(function () use ($workspace, $input, $id) {
            Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $category = $id ? $workspace->categories()->findOrFail($id) : null;
            $input['name'] = trim((string) ($input['name'] ?? ''));
            $type = $category?->type ?? ($input['type'] ?? null);
            $data = validator(['name' => $input['name'], 'type' => $type], [
                'type' => ['required', Rule::enum(EntryType::class)],
                'name' => ['required', 'string', 'max:80', Rule::unique('categories', 'name')
                    ->where('workspace_id', $workspace->id)->where('type', $type)->ignore($category?->id)],
            ], ['name.unique' => 'Já existe uma categoria com esse nome neste tipo.'], ['name' => 'nome da categoria', 'type' => 'tipo'])->validate();

            if ($category) {
                $category->update(['name' => $data['name']]);

                return $category->fresh();
            }

            return $workspace->categories()->create($data);
        });
    }

    /** Exclui a categoria; os lançamentos que a usavam ficam sem categoria. */
    public function delete(Workspace $workspace, int $id): void
    {
        $this->authorize($workspace);
        DB::transaction(function () use ($workspace, $id) {
            Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $category = $workspace->categories()->findOrFail($id);
            $workspace->entries()->where('category_id', $category->id)->update(['category_id' => null]);
            $category->delete();
        });
    }
}
