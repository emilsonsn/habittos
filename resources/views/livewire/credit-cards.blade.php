<div class="credit-page">
    @php
        $money = fn ($value) => \App\Services\Money::format((int) $value);
        $selectedMonth = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month);
        $colors = \App\Models\CreditCard::COLORS;
    @endphp
    @if ($message)<div class="notice success" role="status">{{ $message }}</div>@endif
    @error('card')<div class="notice" role="alert">{{ $message }}</div>@enderror
    @error('purchase')<div class="notice" role="alert">{{ $message }}</div>@enderror
    @error('month')<p class="field-error" role="alert">{{ $message }}</p>@enderror

    <div class="page-heading">
        <div>
            <span class="eyebrow">SEU DINHEIRO, COM DIREÇÃO</span>
            <h1>Cartões de crédito<span class="heading-dot">.</span></h1>
            <p>Seus limites e compras, tudo sob controle.</p>
        </div>
        <div class="actions">
            <label class="sr-only" for="invoice-month">Mês da fatura</label>
            <input id="invoice-month" type="month" wire:model.live="month" aria-label="Mês da fatura">
            @can('finance.create', $workspace)
                <button type="button" class="button" wire:click="createPurchase" @disabled($cards->isEmpty()) aria-haspopup="dialog">+ Nova compra</button>
            @endcan
        </div>
    </div>

    <section class="credit-overview" aria-label="Resumo dos cartões">
        <div class="metrics credit-overview-grid">
            <div class="metric balance credit-primary-metric">
                <div class="metric-label">Limite total <span aria-hidden="true">↗</span></div>
                <strong>{{ $money($totalLimit) }}</strong><small>Somando todos os seus cartões</small>
            </div>
            <div class="metric">
                <div class="metric-label">Fatura acumulada <span aria-hidden="true">↗</span></div>
                <strong>{{ $money($invoiceToDate) }}</strong><small>{{ ucfirst($selectedMonth->translatedFormat('F \d\e Y')) }} · compras até hoje</small>
            </div>
            <div class="metric">
                <div class="metric-label">Limite disponível <span aria-hidden="true">◇</span></div>
                <strong>{{ $money($totalLimit - $totalCommitted) }}</strong><small>{{ $money($totalCommitted) }} comprometido em compras</small>
            </div>
        </div>
    </section>

    <section class="panel credit-section" aria-labelledby="credit-cards-title">
        <div class="section-heading credit-section-heading">
            <div><span class="eyebrow">SEUS CARTÕES</span><h2 id="credit-cards-title">Um lugar para cada cartão <span class="count">{{ $cards->count() }}</span></h2><p>Consulte seus limites e acompanhe cada fatura.</p></div>
            @can('finance.create', $workspace)<button type="button" class="button secondary" wire:click="createCard" aria-haspopup="dialog">+ Cadastrar cartão</button>@endcan
        </div>
        <div class="credit-card-grid">
            @forelse ($cards as $card)
                <article class="credit-card-item" wire:key="credit-card-{{ $card->id }}">
                    <div @class(['credit-card-art', 'credit-card-art-light' => in_array($card->color, \App\Models\CreditCard::LIGHT_COLORS, true)]) style="--card-color: {{ $card->color }}">
                        <div class="credit-card-art-top"><span class="credit-card-chip" aria-hidden="true"></span>@if ($card->network)<x-card-network :network="$card->network" />@else<x-icon name="finance" />@endif</div>
                        <div class="credit-card-art-bottom"><div><small>CARTÃO DE CRÉDITO</small><strong>{{ $card->name }}</strong></div><div class="credit-card-art-limit"><small>LIMITE TOTAL</small><strong>{{ $money($card->limit_cents) }}</strong></div></div>
                    </div>
                    <div class="credit-card-details">
                        <div><span>Disponível</span><strong>{{ $money($card->limit_cents - $card->committed) }}</strong></div>
                        <div class="credit-card-actions">
                            @can('finance.update', $workspace)<button type="button" class="credit-icon-button" wire:click="editCard({{ $card->id }})" aria-label="Editar cartão {{ $card->name }}" title="Editar cartão" aria-haspopup="dialog"><x-icon name="pencil" /></button>@endcan
                            @can('finance.delete', $workspace)<button type="button" class="credit-icon-button danger" wire:click="deleteCard({{ $card->id }})" aria-label="Excluir cartão {{ $card->name }}" title="Excluir cartão" data-confirm="O cartão será excluído. Cartões com compras ou faturas registradas não podem ser excluídos." data-confirm-title="Excluir cartão?" data-confirm-label="Excluir cartão" data-confirm-subject="{{ $card->name }}"><x-icon name="trash" /></button>@endcan
                        </div>
                    </div>
                    <div class="credit-card-invoice">
                        <span>Fatura {{ $selectedMonth->format('m/Y') }} @if ($card->invoicePayment)<small>· Paga</small>@endif</span>
                        <strong>{{ $money($card->invoiceTotal) }}</strong>
                    </div>
                    <p class="credit-card-dates">Fecha dia {{ $card->closing_day }} <span>·</span> vence dia {{ $card->due_day }}</p>
                </article>
            @empty
                <div class="credit-empty"><span class="credit-empty-icon"><x-icon name="finance" /></span><div><strong>Seus cartões começam aqui.</strong><p>Cadastre seu primeiro cartão para acompanhar o limite e as compras.</p></div></div>
            @endforelse
        </div>
    </section>

    <section class="panel credit-section credit-purchases" aria-labelledby="credit-purchases-title">
        <div class="section-heading credit-section-heading">
            <div><span class="eyebrow">CADA COMPRA CONTA</span><h2 id="credit-purchases-title">Compras no cartão</h2><p>Parcelas da fatura de {{ $selectedMonth->format('m/Y') }}.</p></div>
            <span class="credit-month-badge">{{ ucfirst($selectedMonth->translatedFormat('F \d\e Y')) }}</span>
        </div>
        @forelse ($cards->filter(fn ($card) => $card->invoiceItems->isNotEmpty()) as $card)
            <div class="credit-invoice" wire:key="invoice-{{ $card->id }}-{{ $month }}">
                <div class="credit-invoice-heading"><div class="credit-invoice-name"><span class="credit-color-dot" style="--card-color: {{ $card->color }}"></span><div><strong>{{ $card->name }}</strong><small>Vencimento dia {{ $card->due_day }}</small></div></div><div class="credit-invoice-total"><span class="tag {{ $card->invoicePayment ? 'settled' : 'pending' }}">{{ $card->invoicePayment ? 'Paga' : 'Em aberto' }}</span><strong>{{ $money($card->invoiceTotal) }}</strong></div></div>
                <div class="table-scroll"><table><thead><tr><th>Descrição</th><th>Data da compra</th><th>Parcela</th><th class="number">Valor</th><th><span class="sr-only">Ações</span></th></tr></thead><tbody>
                    @foreach ($card->invoiceItems as $item)
                        <tr wire:key="installment-{{ $item['installment']->id }}"><td><strong>{{ $item['purchase']->description }}</strong></td><td>{{ $item['purchase']->purchased_on->format('d/m/Y') }}</td><td>{{ $item['installment']->number }}/{{ $item['purchase']->installments }}</td><td class="number">{{ $money($item['installment']->amount_cents) }}</td><td>@can('finance.delete', $workspace) @if (! $card->invoicePayment)<button type="button" class="credit-icon-button danger" wire:click="deletePurchase({{ $item['purchase']->id }})" aria-label="Excluir compra {{ $item['purchase']->description }}" title="Excluir compra" data-confirm="Todas as parcelas desta compra serão excluídas." data-confirm-title="Excluir compra?" data-confirm-label="Excluir compra" data-confirm-subject="{{ $item['purchase']->description }}"><x-icon name="trash" /></button>@endif @endcan</td></tr>
                    @endforeach
                </tbody></table></div>
                @if ($card->invoicePayment)
                    @can('finance.delete', $workspace)
                        <div class="credit-payment">
                            <button type="button" class="button secondary" wire:click="undoInvoicePayment({{ $card->id }}, {{ $card->invoicePayment->id }})"
                                wire:loading.attr="disabled" data-confirm="A fatura voltará a ficar em aberto. A despesa será removida do financeiro e o valor voltará a comprometer o limite do cartão."
                                data-confirm-title="Desfazer pagamento da fatura?" data-confirm-label="Desfazer pagamento"
                                data-confirm-subject="{{ $card->name }} · {{ $selectedMonth->format('m/Y') }} · {{ $money($card->invoiceTotal) }}">Desfazer pagamento</button>
                        </div>
                    @endcan
                @else
                    @can('finance.create', $workspace)
                        <div class="credit-payment"><label>Data do pagamento<input type="date" wire:model="paymentDate" required></label><button type="button" class="button secondary" wire:click="payInvoice({{ $card->id }})" wire:loading.attr="disabled">Pagar fatura integral</button></div>
                        @error('paymentDate')<p class="field-error">{{ $message }}</p>@enderror
                    @endcan
                @endif
            </div>
        @empty
            <div class="credit-empty credit-purchases-empty"><span class="credit-empty-icon"><x-icon name="finance" /></span><div><strong>Nenhuma compra nesta fatura.</strong><p>As compras e parcelas do mês selecionado aparecerão aqui.</p></div></div>
        @endforelse
    </section>

    @if ($cardFormOpen)
        <dialog class="app-dialog entry-dialog" wire:ignore.self aria-labelledby="credit-card-dialog-title" x-data x-init="$nextTick(() => $el.showModal())" @cancel.prevent="$wire.cancelCard()">
            <div class="dialog-content form-stack"><div class="dialog-top"><div><span class="eyebrow">SEUS CARTÕES</span><h2 id="credit-card-dialog-title">{{ $editingCardId ? 'Editar cartão' : 'Novo cartão' }}</h2></div><button type="button" class="icon-close" wire:click="cancelCard" aria-label="Fechar">×</button></div>
                <form wire:submit="saveCard" class="form-stack">
                    <label>Nome do cartão<input type="text" wire:model="name" maxlength="100" placeholder="Ex.: Cartão do dia a dia" required autofocus>@error('name')<span class="field-error">{{ $message }}</span>@enderror</label>
                    <label>Limite total (R$)<x-money-input model="limit" required />@error('limit')<span class="field-error">{{ $message }}</span>@enderror</label>
                    <div class="form-grid"><label>Dia de fechamento<input type="number" wire:model="closingDay" min="1" max="31" required>@error('closingDay')<span class="field-error">{{ $message }}</span>@enderror</label><label>Dia de vencimento<input type="number" wire:model="dueDay" min="1" max="31" required>@error('dueDay')<span class="field-error">{{ $message }}</span>@enderror</label></div>
                    <label>Bandeira <span class="muted">(opcional)</span>
                        <select wire:model="network">
                            <option value="">Sem bandeira</option>
                            @foreach (\App\Models\CreditCard::NETWORKS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                        @error('network')<span class="field-error">{{ $message }}</span>@enderror
                    </label>
                    <fieldset class="credit-color-field"><legend>Cor do cartão</legend><div class="credit-color-options">@foreach($colors as $hex => $label)<label class="credit-color-option" title="{{ $label }}"><input type="radio" wire:model.live="color" value="{{ $hex }}" aria-label="{{ $label }}"><span style="--card-color: {{ $hex }}"></span></label>@endforeach</div><small class="credit-color-selection">{{ $colors[$color] ?? 'Escolha uma cor' }}</small>@error('color')<span class="field-error">{{ $message }}</span>@enderror</fieldset>
                    <div class="dialog-actions"><button type="button" class="button secondary" wire:click="cancelCard">Cancelar</button><button class="button" wire:loading.attr="disabled" wire:target="saveCard">Salvar cartão</button></div>
                </form>
            </div>
        </dialog>
    @endif
    @if ($purchaseFormOpen)
        <dialog class="app-dialog entry-dialog" wire:ignore.self aria-labelledby="credit-purchase-dialog-title" x-data x-init="$nextTick(() => $el.showModal())" @cancel.prevent="$wire.closePurchase()">
            <div class="dialog-content form-stack"><div class="dialog-top"><div><span class="eyebrow">CADA COMPRA CONTA</span><h2 id="credit-purchase-dialog-title">Nova compra</h2></div><button type="button" class="icon-close" wire:click="closePurchase" aria-label="Fechar">×</button></div>
                <form wire:submit="savePurchase" class="form-stack">
                    <label>Cartão<select wire:model="cardId" required><option value="">Selecione um cartão</option>@foreach($cards as $card)<option value="{{ $card->id }}">{{ $card->name }}</option>@endforeach</select>@error('cardId')<span class="field-error">{{ $message }}</span>@enderror</label>
                    <label>Descrição<input type="text" wire:model="description" maxlength="150" placeholder="Ex.: Compra do mês" required>@error('description')<span class="field-error">{{ $message }}</span>@enderror</label>
                    <div class="form-grid"><label>Valor total (R$)<x-money-input model="amount" required />@error('amount')<span class="field-error">{{ $message }}</span>@enderror</label><label>Parcelas<input type="number" wire:model="installments" min="1" max="120" required>@error('installments')<span class="field-error">{{ $message }}</span>@enderror</label></div>
                    <label>Data da compra<input type="date" wire:model="purchasedOn" required>@error('purchasedOn')<span class="field-error">{{ $message }}</span>@enderror</label>
                    <div class="dialog-actions"><button type="button" class="button secondary" wire:click="closePurchase">Cancelar</button><button class="button" wire:loading.attr="disabled" wire:target="savePurchase">Registrar compra</button></div>
                </form>
            </div>
        </dialog>
    @endif
</div>
