<?php

namespace App\Livewire;

use App\Enums\EntryType;
use App\Enums\Permission;
use App\Models\Workspace;
use App\Services\ManageCategories;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class CategoryManager extends Component
{
    #[Locked]
    public int $workspaceId;

    #[Locked]
    public bool $open = false;

    #[Locked]
    public int $dialogVersion = 0;

    public string $type = 'expense';

    public string $newName = '';

    #[Locked]
    public ?int $editingId = null;

    public string $editingName = '';

    public ?string $feedback = null;

    protected function workspace(): Workspace
    {
        abort_unless(auth()->check(), 401);
        $workspace = auth()->user()->workspaces()->findOrFail($this->workspaceId);
        Gate::authorize(Permission::BudgetManage->value, $workspace);

        return $workspace;
    }

    public function mount(int $workspaceId): void
    {
        $this->workspaceId = $workspaceId;
    }

    #[On('open-category-manager')]
    public function openManager(int $workspaceId, string $type): void
    {
        if ($workspaceId !== $this->workspaceId) {
            return;
        }
        $this->workspace();
        $this->type = EntryType::tryFrom($type)?->value ?? EntryType::Expense->value;
        $this->reset('newName', 'editingId', 'editingName', 'feedback');
        $this->resetValidation();
        $this->dialogVersion++;
        $this->open = true;
    }

    public function updatedType(): void
    {
        $this->type = EntryType::tryFrom($this->type)?->value ?? EntryType::Expense->value;
        $this->reset('newName', 'editingId', 'editingName', 'feedback');
        $this->resetValidation();
    }

    public function create(): void
    {
        $this->feedback = null;
        $workspace = $this->workspace();
        $this->resetValidation();
        try {
            $category = app(ManageCategories::class)->save($workspace, ['name' => $this->newName, 'type' => $this->type]);
        } catch (ValidationException $exception) {
            $this->addErrors($exception, 'newName');

            return;
        }
        $this->newName = '';
        $this->feedback = "Categoria “{$category->name}” criada.";
        $this->dispatch('categories-changed', workspaceId: $this->workspaceId, type: $category->type, createdId: $category->id);
    }

    public function startEditing(int $id): void
    {
        $category = $this->workspace()->categories()->where('type', $this->type)->findOrFail($id);
        $this->resetValidation();
        $this->feedback = null;
        $this->editingId = $category->id;
        $this->editingName = $category->name;
    }

    public function cancelEditing(): void
    {
        $this->reset('editingId', 'editingName');
        $this->resetValidation();
    }

    public function saveEditing(): void
    {
        abort_if($this->editingId === null, 422);
        $this->feedback = null;
        $workspace = $this->workspace();
        $this->resetValidation();
        try {
            $category = app(ManageCategories::class)->save($workspace, ['name' => $this->editingName], $this->editingId);
        } catch (ValidationException $exception) {
            $this->addErrors($exception, 'editingName');

            return;
        }
        $this->cancelEditing();
        $this->feedback = 'Categoria atualizada.';
        $this->dispatch('categories-changed', workspaceId: $this->workspaceId, type: $category->type);
    }

    public function delete(int $id): void
    {
        $workspace = $this->workspace();
        $category = $workspace->categories()->where('type', $this->type)->findOrFail($id);
        app(ManageCategories::class)->delete($workspace, $category->id);
        if ($this->editingId === $category->id) {
            $this->cancelEditing();
        }
        $this->feedback = 'Categoria excluída.';
        $this->dispatch('categories-changed', workspaceId: $this->workspaceId, type: $category->type, deletedId: $category->id);
    }

    public function close(): void
    {
        $this->reset('open', 'newName', 'editingId', 'editingName', 'feedback');
        $this->resetValidation();
    }

    private function addErrors(ValidationException $exception, string $field): void
    {
        foreach ($exception->errors() as $messages) {
            foreach ($messages as $message) {
                $this->addError($field, $message);
            }
        }
    }

    public function render()
    {
        return view('livewire.category-manager', [
            'categories' => $this->open
                ? $this->workspace()->categories()->where('type', $this->type)->withCount('entries')->orderBy('name')->get()
                : collect(),
        ]);
    }
}
