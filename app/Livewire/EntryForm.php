<?php

namespace App\Livewire;

use App\Enums\EntryType;
use App\Enums\FinanceSection;
use App\Enums\Permission;
use App\Models\Entry;
use App\Models\Workspace;
use App\Services\EntryRules;
use App\Services\Money;
use App\Services\SaveEntry;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class EntryForm extends Component
{
    #[Locked]
    public int $workspaceId;

    #[Locked]
    public ?int $entryId = null;

    #[Locked]
    public string $section = 'entries';

    public array $form = [];

    public ?string $success = null;

    #[Locked]
    public int $formVersion = 0;

    protected function workspace(): Workspace
    {
        abort_unless(auth()->check(), 401);
        $workspace = auth()->user()->workspaces()->findOrFail($this->workspaceId);
        Gate::authorize($this->entryId ? 'finance.update' : 'finance.create', $workspace);

        return $workspace;
    }

    public function mount(int $workspaceId, ?int $entryId = null, string $section = 'entries'): void
    {
        $this->workspaceId = $workspaceId;
        $this->entryId = $entryId;
        $this->section = $section;
        $workspace = $this->workspace();
        $entry = $entryId ? $workspace->entries()->findOrFail($entryId) : null;
        abort_if($entry && $entry->creditCardPayment()->exists(), 403);
        $this->form = $entry ? [
            'description' => $entry->description,
            'type' => $entry->type,
            'amount' => (string) ($entry->amount_cents / 100),
            'date' => $entry->date->format('Y-m-d'),
            'category_id' => $entry->category_id,
            'paid' => $entry->paid,
            'is_fixed' => $entry->is_fixed,
            'is_installment' => $entry->is_installment,
            'counts_toward_weekly_spending' => $entry->counts_toward_weekly_spending,
            'notes' => $entry->notes,
        ] : $this->defaultForm();
    }

    private function defaultForm(): array
    {
        $section = FinanceSection::tryFrom($this->section);

        return [
            'description' => '',
            'type' => match ($section) {
                FinanceSection::FixedIncome => EntryType::Income->value,
                FinanceSection::Investments => EntryType::Investment->value,
                default => EntryType::Expense->value,
            },
            'amount' => '',
            'date' => now()->toDateString(),
            'category_id' => null,
            'paid' => true,
            'is_fixed' => in_array($section, [FinanceSection::FixedIncome, FinanceSection::FixedExpenses], true),
            'is_installment' => $section === FinanceSection::InstallmentExpenses,
            'counts_toward_weekly_spending' => true,
            'notes' => null,
        ];
    }

    private function persist(): Entry
    {
        $this->success = null;
        $workspace = $this->workspace();
        if (($this->form['category_id'] ?? null) === '') {
            $this->form['category_id'] = null;
        }
        $rules = collect(EntryRules::forWorkspace($workspace->id, $this->form['type'] ?? null))->mapWithKeys(fn ($rule, $key) => ['form.'.$key => $rule])->all();
        $validated = $this->validate($rules)['form'];
        $validated['amount_cents'] = Money::cents($validated['amount']);
        unset($validated['amount']);

        return app(SaveEntry::class)->handle($workspace, $validated, $this->entryId);
    }

    public function save(): void
    {
        $this->persist();
        $this->dispatch('entry-saved', workspaceId: $this->workspaceId);
    }

    public function saveAndCreateAnother(): void
    {
        abort_if($this->entryId !== null, 403);
        $this->persist();
        $this->form = $this->defaultForm();
        $this->resetValidation();
        $this->formVersion++;
        $this->success = 'Lançamento registrado. Você já pode cadastrar o próximo.';
        $this->dispatch('entry-saved', workspaceId: $this->workspaceId, close: false);
    }

    public function updatedForm(mixed $value, string $key): void
    {
        // Cada categoria pertence a um tipo de registro; ao trocar o tipo, a seleção anterior deixa de valer.
        if ($key === 'type') {
            $this->form['category_id'] = null;
        }
    }

    public function manageCategories(): void
    {
        Gate::authorize(Permission::BudgetManage->value, $this->workspace());
        $this->dispatch('open-category-manager', workspaceId: $this->workspaceId, type: (string) ($this->form['type'] ?? EntryType::Expense->value))->to(CategoryManager::class);
    }

    #[On('categories-changed')]
    public function categoriesChanged(int $workspaceId, string $type, ?int $createdId = null, ?int $deletedId = null): void
    {
        if ($workspaceId !== $this->workspaceId) {
            return;
        }
        $selected = $this->form['category_id'] ?? null;
        if ($deletedId !== null && (string) $selected === (string) $deletedId) {
            $this->form['category_id'] = null;
        }
        if ($createdId !== null && $type === ($this->form['type'] ?? null) && empty($this->form['category_id'])) {
            $this->form['category_id'] = $createdId;
        }
    }

    public function cancel(): void
    {
        $this->dispatch('entry-form-cancelled', workspaceId: $this->workspaceId);
    }

    public function render()
    {
        $workspace = $this->workspace();

        return view('livewire.entry-form', ['workspace' => $workspace, 'categories' => $workspace->categories()->where('type', (string) ($this->form['type'] ?? ''))->orderBy('name')->get()]);
    }
}
