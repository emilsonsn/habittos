<?php

namespace App\Livewire;

use App\Enums\FinanceSection;
use App\Enums\FinancialIndicator;
use App\Enums\Permission;
use App\Models\Workspace;
use App\Services\FinancialCalendar;
use App\Services\FinancialSummary;
use App\Services\Money;
use App\Services\OpenFinancialMonth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Normalizer;

class FinanceDashboard extends Component
{
    #[Locked]
    public int $workspaceId;

    #[Url(history: true)]
    public string $month = '';

    #[Url(as: 'category', except: [])]
    public array $categoryFilter = [];

    public string $entrySearch = '';

    #[Locked]
    public string $section = 'dashboard';

    public string $selectedMonth = '';

    public string $reserveInput = '0';

    public string $message = '';

    #[Locked]
    public bool $editingCycle = false;

    public string $cycleStartInput = '';

    public string $cycleEndInput = '';

    #[Locked]
    public ?string $synchronizingMonth = null;

    #[Locked]
    public ?string $editingIndicator = null;

    public string $indicatorValue = '';

    #[Locked]
    public bool $entryFormOpen = false;

    #[Locked]
    public ?int $editingEntryId = null;

    #[Locked]
    public int $entryFormVersion = 0;

    #[Locked]
    public ?int $selectedWeek = null;

    public function showWeekEntries(int $week): void
    {
        $this->workspace();
        abort_unless($this->section === FinanceSection::Dashboard->value && $week >= 1 && $week <= 4, 404);
        $this->selectedWeek = $week;
    }

    public function closeWeekEntries(): void
    {
        $this->reset('selectedWeek');
    }

    public function createEntry(): void
    {
        Gate::authorize(Permission::FinanceCreate->value, $this->workspace());
        $this->editingEntryId = null;
        $this->entryFormVersion++;
        $this->entryFormOpen = true;
    }

    public function editEntry(int $id): void
    {
        $workspace = $this->workspace();
        Gate::authorize(Permission::FinanceUpdate->value, $workspace);
        $entry = $workspace->entries()->findOrFail($id);
        abort_if($entry->creditCardPayment()->exists(), 403);
        $this->editingEntryId = $entry->id;
        $this->entryFormVersion++;
        $this->entryFormOpen = true;
    }

    public function closeEntryForm(): void
    {
        $this->reset('entryFormOpen', 'editingEntryId');
    }

    #[On('entry-form-cancelled')]
    public function cancelEntryForm(int $workspaceId): void
    {
        if ($workspaceId === $this->workspaceId) {
            $this->closeEntryForm();
        }
    }

    #[On('entry-saved')]
    public function entrySaved(int $workspaceId, bool $close = true): void
    {
        if ($workspaceId !== $this->workspaceId) {
            return;
        }
        $this->workspace();
        $this->message = $this->editingEntryId ? 'Lançamento atualizado.' : 'Lançamento registrado.';
        if ($close) {
            $this->closeEntryForm();
        }
        $this->loadBudget();
    }

    public function startEditingCycle(): void
    {
        $workspace = $this->workspace();
        Gate::authorize(Permission::BudgetManage->value, $workspace);
        $this->validate(['month' => ['required', 'date_format:Y-m']]);
        $this->resetValidation();
        $this->loadCycleDates($workspace);
        $this->editingCycle = true;
    }

    public function cancelCycle(): void
    {
        $this->reset('editingCycle', 'cycleStartInput', 'cycleEndInput');
        $this->resetValidation();
    }

    public function saveCycle(): void
    {
        $workspace = $this->workspace();
        Gate::authorize(Permission::BudgetManage->value, $workspace);
        $this->validate(['month' => ['required', 'date_format:Y-m']]);
        app(FinancialCalendar::class)->savePeriod($workspace, $this->month, $this->cycleStartInput, $this->cycleEndInput);
        $this->cancelCycle();
        $this->message = 'Ciclo atualizado. O ciclo anterior termina na véspera do início e o próximo começa no dia seguinte ao fim informado. As datas dos lançamentos foram preservadas.';
    }

    public function startEditingIndicator(string $indicator): void
    {
        $workspace = $this->workspace();
        Gate::authorize(Permission::BudgetManage->value, $workspace);
        $column = FinancialIndicator::tryFrom($indicator)?->editableColumn();
        abort_unless($column, 422);
        $this->validate(['month' => ['required', 'date_format:Y-m']]);
        $value = $workspace->budgets()->where('month', $this->month)->value($column);
        $this->resetValidation();
        $this->message = '';
        $this->editingIndicator = $indicator;
        $this->indicatorValue = $value !== null ? number_format($value / 100, 2, '.', '') : '';
    }

    public function cancelIndicator(): void
    {
        $this->reset('editingIndicator', 'indicatorValue');
        $this->resetValidation();
    }

    public function saveIndicator(): void
    {
        $workspace = $this->workspace();
        Gate::authorize(Permission::BudgetManage->value, $workspace);
        $column = FinancialIndicator::tryFrom($this->editingIndicator ?? '')?->editableColumn();
        abort_unless($column, 422);
        $this->validate([
            'month' => ['required', 'date_format:Y-m'],
            'indicatorValue' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99'],
        ], attributes: ['indicatorValue' => 'valor']);
        $value = $this->indicatorValue !== '' ? Money::cents($this->indicatorValue) : null;
        $workspace->budgets()->updateOrCreate(['month' => $this->month], [$column => $value]);
        $this->cancelIndicator();
        $this->loadBudget();
        $this->message = 'Indicador atualizado.';
    }

    public function mount(int $workspaceId, string $month, string $section = 'dashboard'): void
    {
        $this->section = FinanceSection::from($section)->value;
        $this->workspaceId = $workspaceId;
        $this->month = $month;
        $this->selectedMonth = $month;
        $this->loadBudget();
        if (request()->filled('edit-entry')) {
            $data = request()->validate(['edit-entry' => ['required', 'integer', 'min:1']]);
            $this->editEntry((int) $data['edit-entry']);
        } elseif (request()->boolean('new-entry')) {
            $this->createEntry();
        }
    }

    protected function workspace(): Workspace
    {
        abort_unless(auth()->check(), 401);
        $workspace = auth()->user()->workspaces()->findOrFail($this->workspaceId);
        Gate::authorize(Permission::FinanceView->value, $workspace);

        return $workspace;
    }

    protected function loadBudget(): void
    {
        $this->closeWeekEntries();
        $this->cancelIndicator();
        $this->cancelCycle();
        $this->reset('synchronizingMonth');
        $budget = $this->workspace()->budgets()->where('month', $this->month)->first();
        $this->reserveInput = (string) (($budget?->reserve_cents ?? 0) / 100);
    }

    public function openCurrentMonth(): void
    {
        $month = app(FinancialCalendar::class)->monthForDate($this->workspace(), now(config('app.timezone'))->toDateString());
        $this->openMonth($month);
    }

    public function updatedSelectedMonth(): void
    {
        $this->openMonth();
    }

    public function openMonth(?string $month = null): void
    {
        $target = $month ?? $this->selectedMonth;
        validator(['month' => $target], ['month' => ['required', 'date_format:Y-m']])->validate();
        $workspace = $this->workspace();
        $this->resetValidation();
        $this->message = '';
        $this->closeEntryForm();
        $this->month = $target;
        $this->selectedMonth = $target;
        $this->loadBudget();
        $this->dispatch('financial-month-changed', month: $target);
    }

    private function loadCycleDates(Workspace $workspace): void
    {
        $period = app(FinancialCalendar::class)->period($workspace, $this->month);
        $this->cycleStartInput = $period['start']->toDateString();
        $this->cycleEndInput = $period['end']->subDay()->toDateString();
    }

    public function startSynchronization(): void
    {
        $workspace = $this->workspace();
        Gate::authorize(Permission::FinanceCreate->value, $workspace);
        Gate::authorize(Permission::BudgetManage->value, $workspace);
        $this->validate(['month' => ['required', 'date_format:Y-m']]);
        $summary = app(FinancialSummary::class)->forMonth($workspace, $this->month);
        if ($summary['entries']->isNotEmpty()) {
            throw ValidationException::withMessages(['synchronization' => 'Este mês já possui lançamentos e não pode ser sincronizado.']);
        }
        $this->cancelCycle();
        $this->message = '';
        $this->loadCycleDates($workspace);
        $this->synchronizingMonth = $this->month;
        $this->dispatch('open-month-sync');
    }

    public function cancelSynchronization(): void
    {
        $this->reset('synchronizingMonth', 'cycleStartInput', 'cycleEndInput');
        $this->resetValidation();
    }

    public function synchronizePreviousMonth(): void
    {
        $workspace = $this->workspace();
        Gate::authorize(Permission::FinanceCreate->value, $workspace);
        Gate::authorize(Permission::BudgetManage->value, $workspace);
        abort_unless($this->synchronizingMonth === $this->month, 422);
        $this->resetValidation();
        $this->message = '';
        $copied = app(OpenFinancialMonth::class)->handle($workspace, $this->month, $this->cycleStartInput, $this->cycleEndInput);
        $this->cancelSynchronization();
        $this->message = $copied > 0
            ? $copied.' lançamento(s) fixo(s) ou parcelado(s) copiado(s) do mês anterior como pendentes. Ciclo salvo.'
            : 'Ciclo salvo. O mês anterior não possui receitas ou gastos fixos nem despesas parceladas para sincronizar.';
        $this->dispatch('close-month-sync');
    }

    public function updatedMonth(): void
    {
        $this->validate(['month' => ['required', 'date_format:Y-m']]);
        $this->selectedMonth = $this->month;
        $this->closeEntryForm();
        $this->loadBudget();
        $this->dispatch('financial-month-changed', month: $this->month);
    }

    public function saveBudget(): void
    {
        $workspace = $this->workspace();
        Gate::authorize(Permission::BudgetManage->value, $workspace);
        $this->validate([
            'month' => ['required', 'date_format:Y-m'],
            'reserveInput' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99'],
        ]);
        $workspace->budgets()->updateOrCreate(['month' => $this->month], [
            'reserve_cents' => Money::cents($this->reserveInput),
        ]);
        $this->message = 'Planejamento salvo.';
    }

    #[On('categories-changed')]
    public function categoriesChanged(int $workspaceId, string $type, ?int $createdId = null, ?int $deletedId = null): void
    {
        if ($workspaceId === $this->workspaceId && $deletedId !== null) {
            $this->categoryFilter = array_values(array_filter($this->categoryFilter, fn ($id) => (string) $id !== (string) $deletedId));
        }
    }

    public function deleteEntry(int $id): void
    {
        $workspace = $this->workspace();
        Gate::authorize(Permission::FinanceDelete->value, $workspace);
        $entry = $workspace->entries()->findOrFail($id);
        abort_if($entry->creditCardPayment()->exists(), 403);
        $entry->delete();
        $this->message = 'Lançamento excluído.';
    }

    public function togglePaid(int $id): void
    {
        $workspace = $this->workspace();
        Gate::authorize(Permission::FinanceUpdate->value, $workspace);
        $entry = $workspace->entries()->findOrFail($id);
        abort_if($entry->creditCardPayment()->exists(), 403);
        $entry->update(['paid' => ! $entry->paid]);
        $this->message = $entry->paid ? 'Lançamento efetivado.' : 'Lançamento marcado como pendente.';
    }

    public function render()
    {
        $this->validate(['month' => ['required', 'date_format:Y-m']]);
        $workspace = $this->workspace();

        $summary = app(FinancialSummary::class)->forMonth($workspace, $this->month);
        if ($this->section === FinanceSection::Entries->value && $this->categoryFilter !== []) {
            $selectedCategories = array_map('strval', $this->categoryFilter);
            $summary['entries'] = $summary['entries']->filter(fn ($entry) => in_array(
                $entry->category_id === null ? 'uncategorized' : (string) $entry->category_id,
                $selectedCategories,
                true,
            ));
        }

        $search = trim($this->entrySearch);
        if ($this->section === FinanceSection::Entries->value && $search !== '') {
            $withoutAccents = fn (string $value): string => preg_replace(
                '/\p{Mn}/u',
                '',
                Normalizer::normalize($value, Normalizer::FORM_D) ?: $value,
            ) ?? $value;
            $search = $withoutAccents($search);
            $summary['entries'] = $summary['entries']->filter(fn ($entry) => collect([
                $entry->description,
                $entry->category?->name ?? 'Sem categoria',
                $entry->notes ?? '',
            ])->contains(fn ($field) => Str::contains($withoutAccents($field), $search, ignoreCase: true)));
        }

        return view('livewire.finance-dashboard', $summary + [
            'workspace' => $workspace,
            'financeSection' => FinanceSection::from($this->section),
            'selectedWeekDetails' => $this->selectedWeek === null ? null : $summary['weeks']->firstWhere('number', $this->selectedWeek),
            'categories' => $workspace->categories()->orderBy('name')->get(),
        ]);
    }
}
