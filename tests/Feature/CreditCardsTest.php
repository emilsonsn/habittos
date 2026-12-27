<?php

namespace Tests\Feature;

use App\Livewire\CreditCards;
use App\Livewire\FinanceDashboard;
use App\Models\User;
use App\Services\CreateWorkspace;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CreditCardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_installments_and_invoice_payment_update_limit_and_finances_once(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $component = Livewire::test(CreditCards::class, ['workspaceId' => $workspace->id, 'month' => '2026-02']);
        $component->set('name', 'Principal')->set('limit', '1000.00')->set('closingDay', 25)->set('dueDay', 5)->call('saveCard')->assertHasNoErrors();
        $card = $workspace->creditCards()->firstOrFail();
        $component->set('cardId', $card->id)->set('description', 'Notebook')->set('amount', '100.01')->set('purchasedOn', '2026-01-26')->set('installments', 3)->call('savePurchase')->assertHasNoErrors();
        $purchase = $card->purchases()->firstOrFail();
        $this->assertSame(['2026-03', '2026-04', '2026-05'], $purchase->installmentItems()->orderBy('number')->pluck('invoice_month')->all());
        $this->assertSame([3334, 3334, 3333], $purchase->installmentItems()->orderBy('number')->pluck('amount_cents')->all());
        $component->set('month', '2026-03')->assertSee('Notebook')->assertSee('R$ 899,99')->set('paymentDate', '2026-03-05')->call('payInvoice', $card->id)->assertHasNoErrors()->assertSee('R$ 933,33');
        $this->assertDatabaseHas('entries', ['workspace_id' => $workspace->id, 'amount_cents' => 3334, 'paid' => true]);
        $component->call('payInvoice', $card->id)->assertHasErrors('month');
        $this->assertDatabaseCount('entries', 1);
        $entry = $workspace->entries()->firstOrFail();
        Livewire::test(FinanceDashboard::class, ['workspaceId' => $workspace->id, 'month' => '2026-03', 'section' => 'entries'])->call('togglePaid', $entry->id)->assertForbidden();
        $this->delete(route('entries.destroy', [$workspace, $entry]))->assertForbidden();
        $component->call('deletePurchase', $purchase->id)->assertHasErrors('purchase');
    }

    public function test_undo_invoice_payment_reopens_only_that_invoice_and_restores_committed_limit(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $card = $workspace->creditCards()->create(['name' => 'Principal', 'limit_cents' => 100000, 'closing_day' => 20, 'due_day' => 28]);
        $component = Livewire::test(CreditCards::class, ['workspaceId' => $workspace->id, 'month' => '2026-03']);
        $component->set('cardId', $card->id)->set('description', 'Compra em duas vezes')->set('amount', '300')
            ->set('purchasedOn', '2026-03-10')->set('installments', 2)->call('savePurchase')->assertHasNoErrors()
            ->set('paymentDate', '2026-03-28')->call('payInvoice', $card->id)->assertSee('Desfazer pagamento');
        $payment = $card->invoices()->where('month', '2026-03')->firstOrFail();

        $component->set('month', '2026-04')->set('paymentDate', '2026-04-28')->call('payInvoice', $card->id)->assertHasNoErrors();
        $otherPayment = $card->invoices()->where('month', '2026-04')->firstOrFail();
        $component->call('undoInvoicePayment', $card->id, $payment->id)->assertHasErrors('month');

        $reader = User::factory()->create();
        $workspace->members()->attach($reader, ['permissions' => ['finance.view', 'finance.create']]);
        $this->actingAs($reader);
        Livewire::test(CreditCards::class, ['workspaceId' => $workspace->id, 'month' => '2026-03'])
            ->assertDontSee('Desfazer pagamento')->call('undoInvoicePayment', $card->id, $payment->id)->assertForbidden();

        $this->actingAs($user);
        $component->set('month', '2026-03')->call('undoInvoicePayment', $card->id, $payment->id)
            ->assertHasNoErrors()->assertViewHas('totalCommitted', 15000)->assertSee('Pagar fatura integral');
        $this->assertDatabaseMissing('entries', ['id' => $payment->entry_id]);
        $this->assertDatabaseMissing('credit_card_invoices', ['id' => $payment->id]);
        $this->assertDatabaseHas('entries', ['id' => $otherPayment->entry_id]);
        $this->assertDatabaseHas('credit_card_invoices', ['id' => $otherPayment->id]);
        $this->assertDatabaseCount('credit_card_installments', 2);

        $component->set('paymentDate', '2026-03-29')->call('payInvoice', $card->id)->assertHasNoErrors()
            ->call('undoInvoicePayment', $card->id, $payment->id)->assertHasErrors('month');
        $this->assertDatabaseCount('entries', 2);
    }

    public function test_rejects_excess_limit_and_purchases_in_paid_invoices_and_scopes_access(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $card = $workspace->creditCards()->create(['name' => 'Cartão', 'limit_cents' => 10000, 'closing_day' => 20, 'due_day' => 28]);
        $component = Livewire::test(CreditCards::class, ['workspaceId' => $workspace->id, 'month' => '2026-02']);
        $component->set('cardId', $card->id)->set('description', 'Teste')->set('amount', '101')->set('purchasedOn', '2026-02-10')->call('savePurchase')->assertHasErrors('amount');
        $component->set('amount', '80')->call('savePurchase')->assertHasNoErrors()->set('paymentDate', '2026-02-28')->call('payInvoice', $card->id)->assertHasNoErrors();
        $component->set('description', 'Outra')->set('amount', '1')->call('savePurchase')->assertHasErrors('purchasedOn');
        $reader = User::factory()->create();
        $workspace->members()->attach($reader, ['permissions' => ['finance.view']]);
        $this->actingAs($reader);
        Livewire::test(CreditCards::class, ['workspaceId' => $workspace->id, 'month' => '2026-02'])->call('saveCard')->assertForbidden();
        $other = app(CreateWorkspace::class)->handle($reader, 'Outro');
        Livewire::test(CreditCards::class, ['workspaceId' => $other->id, 'month' => '2026-02'])->assertDontSee('Cartão');
    }

    public function test_summary_counts_only_purchases_until_today_and_card_color_is_saved(): void
    {
        $this->travelTo(Carbon::parse('2026-02-15 12:00:00'));
        $user = User::factory()->create();
        $this->actingAs($user);
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $component = Livewire::test(CreditCards::class, ['workspaceId' => $workspace->id, 'month' => '2026-02']);
        $component->call('createCard')->assertSet('cardFormOpen', true)
            ->set('name', 'Verde')->set('limit', '1000')->set('color', '#087b74')->set('closingDay', 25)->set('dueDay', 28)
            ->call('saveCard')->assertHasNoErrors()->assertSet('cardFormOpen', false);
        $card = $workspace->creditCards()->firstOrFail();
        $this->assertSame('#087b74', $card->color);
        $component->set('cardId', $card->id)->set('description', 'Compra feita')->set('amount', '100')->set('purchasedOn', '2026-02-10')->call('savePurchase')->assertHasNoErrors();
        $component->set('description', 'Compra futura')->set('amount', '50')->set('purchasedOn', '2026-02-20')->call('savePurchase')->assertHasNoErrors();
        $component->assertViewHas('totalLimit', 100000)->assertViewHas('totalCommitted', 15000)->assertViewHas('invoiceToDate', 10000);
        $component->call('deleteCard', $card->id)->assertHasErrors('card');
        $this->assertDatabaseHas('credit_cards', ['id' => $card->id]);
    }

    public function test_empty_card_can_be_deleted_and_reader_cannot_delete(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $card = $workspace->creditCards()->create(['name' => 'Vazio', 'limit_cents' => 10000, 'closing_day' => 1, 'due_day' => 10]);
        $reader = User::factory()->create();
        $workspace->members()->attach($reader, ['permissions' => ['finance.view']]);
        $this->actingAs($reader);
        Livewire::test(CreditCards::class, ['workspaceId' => $workspace->id, 'month' => '2026-02'])->call('deleteCard', $card->id)->assertForbidden();
        $this->actingAs($user);
        Livewire::test(CreditCards::class, ['workspaceId' => $workspace->id, 'month' => '2026-02'])->call('deleteCard', $card->id)->assertHasNoErrors();
        $this->assertDatabaseMissing('credit_cards', ['id' => $card->id]);
    }

    public function test_each_card_displays_full_invoice_for_selected_month_including_earlier_installments(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15 12:00:00'));
        $user = User::factory()->create();
        $this->actingAs($user);
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $first = $workspace->creditCards()->create(['name' => 'Principal', 'limit_cents' => 100000, 'closing_day' => 20, 'due_day' => 28]);
        $second = $workspace->creditCards()->create(['name' => 'Outro', 'limit_cents' => 100000, 'closing_day' => 20, 'due_day' => 28]);
        $component = Livewire::test(CreditCards::class, ['workspaceId' => $workspace->id, 'month' => '2026-03']);
        $component->set('cardId', $first->id)->set('description', 'Parcelado antigo')->set('amount', '300')->set('purchasedOn', '2026-01-10')->set('installments', 3)->call('savePurchase')->assertHasNoErrors();
        $component->set('description', 'Compra março')->set('amount', '25')->set('purchasedOn', '2026-03-10')->set('installments', 1)->call('savePurchase')->assertHasNoErrors();
        $component->set('cardId', $second->id)->set('description', 'Outro cartão')->set('amount', '50')->set('purchasedOn', '2026-03-10')->call('savePurchase')->assertHasNoErrors();
        $component->assertViewHas('cards', fn ($cards) => $cards->firstWhere('id', $first->id)->invoiceTotal === 12500 && $cards->firstWhere('id', $second->id)->invoiceTotal === 5000)
            ->assertSee('Fatura 03/2026')->assertSee('R$ 125,00')
            ->set('month', '2026-02')->assertViewHas('cards', fn ($cards) => $cards->firstWhere('id', $first->id)->invoiceTotal === 10000 && $cards->firstWhere('id', $second->id)->invoiceTotal === 0)
            ->assertSee('Fatura 02/2026')
            ->set('paymentDate', '2026-02-28')->call('payInvoice', $first->id)->assertHasNoErrors()->assertSee('· Paga')
            ->assertViewHas('cards', fn ($cards) => $cards->firstWhere('id', $first->id)->invoiceTotal === 10000 && $cards->firstWhere('id', $first->id)->invoicePayment !== null);
    }

    public function test_brand_colors_can_be_selected_saved_and_edited_and_unknown_colors_are_rejected(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $component = Livewire::test(CreditCards::class, ['workspaceId' => $workspace->id, 'month' => '2026-03']);
        $component->call('createCard')->assertSee('Roxo · Nubank')->assertSee('Laranja · Inter')
            ->set('name', 'Meu cartão')->set('limit', '1000')->set('color', '#820ad1')
            ->call('saveCard')->assertHasNoErrors();
        $card = $workspace->creditCards()->firstOrFail();
        $this->assertSame('#820ad1', $card->color);
        $component->call('editCard', $card->id)->assertSet('color', '#820ad1')
            ->set('color', '#ff7a00')->assertSee('Laranja · Inter')->call('saveCard')->assertHasNoErrors();
        $this->assertSame('#ff7a00', $card->fresh()->color);
        $component->call('editCard', $card->id)->set('color', '#ffffff')->call('saveCard')->assertHasErrors('color');
        $this->assertSame('#ff7a00', $card->fresh()->color);
    }

    public function test_card_network_is_optional_editable_and_shown_on_card(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $component = Livewire::test(CreditCards::class, ['workspaceId' => $workspace->id, 'month' => '2026-03']);
        $component->call('createCard')->set('name', 'Cartão novo')->set('limit', '1000')->call('saveCard')->assertHasNoErrors();
        $card = $workspace->creditCards()->firstOrFail();
        $this->assertNull($card->network);
        foreach (['visa' => 'Visa', 'mastercard' => 'Mastercard', 'elo' => 'Elo', 'amex' => 'American Express', 'hipercard' => 'Hipercard'] as $network => $label) {
            $component->call('editCard', $card->id)->set('network', $network)->call('saveCard')->assertHasNoErrors()
                ->assertSee('Bandeira '.$label);
            $this->assertSame($network, $card->fresh()->network);
        }
        $component->call('editCard', $card->id)->assertSet('network', 'hipercard')->set('network', 'desconhecida')->call('saveCard')->assertHasErrors('network');
        $this->assertSame('hipercard', $card->fresh()->network);
        $component->set('network', '')->call('saveCard')->assertHasNoErrors()->assertDontSee('Bandeira Hipercard');
        $this->assertNull($card->fresh()->network);
    }
}
