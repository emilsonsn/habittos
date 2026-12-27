<?php

namespace App\Livewire;

use App\Models\CreditCard;
use App\Models\CreditCardPurchase;
use App\Models\Workspace;
use App\Services\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CreditCards extends Component
{
    #[Locked]
    public int $workspaceId;

    public string $month;

    public ?int $editingCardId = null;

    public bool $cardFormOpen = false;

    public bool $purchaseFormOpen = false;

    public string $color = '#5b57aa';

    public string $network = '';

    public string $name = '';

    public string $limit = '';

    public int $closingDay = 1;

    public int $dueDay = 10;

    public ?int $cardId = null;

    public string $description = '';

    public string $amount = '';

    public string $purchasedOn = '';

    public int $installments = 1;

    public string $paymentDate = '';

    public ?string $message = null;

    private function workspace(string $permission = 'finance.view'): Workspace
    {
        abort_unless(auth()->check(), 401);
        $workspace = auth()->user()->workspaces()->findOrFail($this->workspaceId);
        Gate::authorize($permission, $workspace);

        return $workspace;
    }

    public function mount(int $workspaceId, string $month): void
    {
        $this->workspaceId = $workspaceId;
        $this->month = $month;
        $this->purchasedOn = now()->toDateString();
        $this->paymentDate = now()->toDateString();
        $this->workspace();
    }

    private function committed(CreditCard $card): int
    {
        $paidMonths = $card->invoices()->pluck('month');

        return (int) DB::table('credit_card_installments')
            ->join('credit_card_purchases', 'credit_card_purchases.id', '=', 'credit_card_installments.credit_card_purchase_id')
            ->where('credit_card_purchases.credit_card_id', $card->id)
            ->whereNotIn('credit_card_installments.invoice_month', $paidMonths)
            ->sum('credit_card_installments.amount_cents');
    }

    public function createCard(): void
    {
        $this->workspace('finance.create');
        $this->cancelCard();
        $this->cardFormOpen = true;
    }

    public function createPurchase(): void
    {
        $this->workspace('finance.create');
        $this->resetValidation();
        $this->purchaseFormOpen = true;
    }

    public function closePurchase(): void
    {
        $this->purchaseFormOpen = false;
        $this->resetValidation();
    }

    public function editCard(int $id): void
    {
        $card = $this->workspace('finance.update')->creditCards()->findOrFail($id);
        $this->editingCardId = $card->id;
        $this->name = $card->name;
        $this->limit = number_format($card->limit_cents / 100, 2, '.', '');
        $this->closingDay = $card->closing_day;
        $this->dueDay = $card->due_day;
        $this->color = $card->color;
        $this->network = $card->network ?? '';
        $this->resetValidation();
        $this->cardFormOpen = true;
    }

    public function cancelCard(): void
    {
        $this->reset('editingCardId', 'name', 'limit', 'closingDay', 'dueDay', 'color', 'network', 'cardFormOpen');
        $this->resetValidation();
    }

    public function saveCard(): void
    {
        $workspace = $this->workspace($this->editingCardId ? 'finance.update' : 'finance.create');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'limit' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999.99'],
            'closingDay' => ['required', 'integer', 'between:1,31'],
            'dueDay' => ['required', 'integer', 'between:1,31'],
            'color' => ['required', Rule::in(array_keys(CreditCard::COLORS))],
            'network' => ['nullable', Rule::in(array_keys(CreditCard::NETWORKS))],
        ]);
        DB::transaction(function () use ($workspace, $data) {
            Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $card = $this->editingCardId ? $workspace->creditCards()->findOrFail($this->editingCardId) : new CreditCard;
            $limit = Money::cents($data['limit']);
            if ($card->exists && $limit < $this->committed($card)) {
                throw ValidationException::withMessages(['limit' => 'O limite não pode ser menor que o valor já comprometido.']);
            }
            if ($card->exists && $card->purchases()->exists() && ($card->closing_day !== $data['closingDay'] || $card->due_day !== $data['dueDay'])) {
                throw ValidationException::withMessages(['closingDay' => 'As datas não podem ser alteradas em cartões com compras registradas.']);
            }
            $card->fill(['name' => trim($data['name']), 'limit_cents' => $limit, 'closing_day' => $data['closingDay'], 'due_day' => $data['dueDay'], 'color' => $data['color'], 'network' => $data['network'] ?: null]);
            if ($card->exists) {
                $card->save();
            } else {
                $workspace->creditCards()->save($card);
            }
        }, attempts: 5);
        $this->cancelCard();
        $this->message = 'Cartão salvo.';
    }

    public function savePurchase(): void
    {
        $workspace = $this->workspace('finance.create');
        $data = $this->validate([
            'cardId' => ['required', 'integer'],
            'description' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999.99'],
            'purchasedOn' => ['required', 'date_format:Y-m-d'],
            'installments' => ['required', 'integer', 'between:1,120'],
        ]);
        DB::transaction(function () use ($workspace, $data) {
            Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $card = $workspace->creditCards()->findOrFail($data['cardId']);
            $amount = Money::cents($data['amount']);
            if ($amount < $data['installments']) {
                throw ValidationException::withMessages(['installments' => 'Cada parcela deve ter pelo menos um centavo.']);
            }
            if ($this->committed($card) + $amount > $card->limit_cents) {
                throw ValidationException::withMessages(['amount' => 'O valor ultrapassa o limite disponível do cartão.']);
            }
            $date = CarbonImmutable::parse($data['purchasedOn']);
            $close = $date->startOfMonth()->day(min($card->closing_day, $date->daysInMonth));
            $closingMonth = $date->greaterThan($close) ? $date->startOfMonth()->addMonth() : $date->startOfMonth();
            $firstMonth = $card->due_day > $card->closing_day ? $closingMonth : $closingMonth->addMonth();
            $months = collect(range(0, $data['installments'] - 1))->map(fn ($i) => $firstMonth->addMonths($i)->format('Y-m'));
            if ($card->invoices()->whereIn('month', $months)->exists()) {
                throw ValidationException::withMessages(['purchasedOn' => 'A compra atingiria uma fatura já paga.']);
            }
            $purchase = $card->purchases()->create(['description' => trim($data['description']), 'purchased_on' => $data['purchasedOn'], 'amount_cents' => $amount, 'installments' => $data['installments']]);
            $base = intdiv($amount, $data['installments']);
            $remainder = $amount % $data['installments'];
            foreach ($months as $index => $month) {
                $purchase->installmentItems()->create(['invoice_month' => $month, 'number' => $index + 1, 'amount_cents' => $base + ($index < $remainder ? 1 : 0)]);
            }
        }, attempts: 5);
        $this->reset('description', 'amount', 'installments');
        $this->closePurchase();
        $this->message = 'Compra registrada e limite atualizado.';
    }

    public function payInvoice(int $id): void
    {
        $workspace = $this->workspace('finance.create');
        $this->validate(['month' => ['required', 'date_format:Y-m'], 'paymentDate' => ['required', 'date_format:Y-m-d']]);
        DB::transaction(function () use ($workspace, $id) {
            Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $card = $workspace->creditCards()->findOrFail($id);
            if ($card->invoices()->where('month', $this->month)->exists()) {
                throw ValidationException::withMessages(['month' => 'Esta fatura já foi paga.']);
            }
            $total = (int) DB::table('credit_card_installments')
                ->join('credit_card_purchases', 'credit_card_purchases.id', '=', 'credit_card_installments.credit_card_purchase_id')
                ->where('credit_card_purchases.credit_card_id', $card->id)
                ->where('credit_card_installments.invoice_month', $this->month)->sum('credit_card_installments.amount_cents');
            if ($total < 1) {
                throw ValidationException::withMessages(['month' => 'Não há compras nesta fatura.']);
            }
            $entry = $workspace->entries()->create(['description' => 'Fatura '.$card->name.' · '.$this->month, 'type' => 'expense', 'amount_cents' => $total, 'date' => $this->paymentDate, 'paid' => true, 'is_fixed' => false, 'is_installment' => false, 'counts_toward_weekly_spending' => false]);
            $card->invoices()->create(['month' => $this->month, 'entry_id' => $entry->id]);
        }, attempts: 5);
        $this->message = 'Fatura paga e despesa registrada no financeiro.';
    }

    public function undoInvoicePayment(int $cardId, int $paymentId): void
    {
        $workspace = $this->workspace('finance.delete');
        $this->validate(['month' => ['required', 'date_format:Y-m']]);
        DB::transaction(function () use ($workspace, $cardId, $paymentId) {
            Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $card = $workspace->creditCards()->findOrFail($cardId);
            $payment = $card->invoices()->where('month', $this->month)->find($paymentId);
            if (! $payment) {
                throw ValidationException::withMessages(['month' => 'Este pagamento não está mais registrado na fatura selecionada.']);
            }

            $entry = $workspace->entries()->findOrFail($payment->entry_id);
            $payment->delete();
            $entry->delete();
        }, attempts: 5);
        $this->message = 'Pagamento desfeito. A fatura está em aberto novamente.';
    }

    public function deleteCard(int $id): void
    {
        $workspace = $this->workspace('finance.delete');
        DB::transaction(function () use ($workspace, $id) {
            Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $card = $workspace->creditCards()->findOrFail($id);
            if ($card->purchases()->exists() || $card->invoices()->exists()) {
                throw ValidationException::withMessages(['card' => 'Não é possível excluir um cartão com compras ou faturas registradas.']);
            }
            $card->delete();
        }, attempts: 5);
        if ($this->cardId === $id) {
            $this->cardId = null;
        }
        $this->message = 'Cartão excluído.';
    }

    public function deletePurchase(int $id): void
    {
        $workspace = $this->workspace('finance.delete');
        DB::transaction(function () use ($workspace, $id) {
            Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $purchase = CreditCardPurchase::query()->whereHas('card', fn ($query) => $query->where('workspace_id', $workspace->id))->findOrFail($id);
            if ($purchase->card->invoices()->whereIn('month', $purchase->installmentItems()->pluck('invoice_month'))->exists()) {
                throw ValidationException::withMessages(['purchase' => 'Uma compra com parcela paga não pode ser excluída.']);
            }
            $purchase->delete();
        }, attempts: 5);
        $this->message = 'Compra excluída e limite atualizado.';
    }

    public function render()
    {
        validator(['month' => $this->month], ['month' => ['required', 'date_format:Y-m']])->validate();
        $workspace = $this->workspace();
        $cards = $workspace->creditCards()->with(['purchases.installmentItems', 'invoices'])->orderBy('name')->get();
        foreach ($cards as $card) {
            $card->committed = $this->committed($card);
            $card->invoiceItems = $card->purchases->flatMap(fn ($purchase) => $purchase->installmentItems->where('invoice_month', $this->month)->map(fn ($installment) => ['purchase' => $purchase, 'installment' => $installment]));
            $card->invoiceTotal = $card->invoiceItems->sum(fn ($item) => $item['installment']->amount_cents);
            $card->invoicePayment = $card->invoices->firstWhere('month', $this->month);
        }

        $totalLimit = $cards->sum('limit_cents');
        $totalCommitted = $cards->sum('committed');
        $invoiceToDate = $cards->sum(fn ($card) => $card->invoiceItems->filter(fn ($item) => $item['purchase']->purchased_on->toDateString() <= now()->toDateString())->sum(fn ($item) => $item['installment']->amount_cents));

        return view('livewire.credit-cards', compact('cards', 'workspace', 'totalLimit', 'totalCommitted', 'invoiceToDate'));
    }
}
