<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Lançamentos · {{ $monthLabel }} · {{ $workspace->name }}</title>
    <style>
        @page { margin: 30px 36px 48px; }
        body { font-family: 'DejaVu Sans', sans-serif; color: #26233d; font-size: 8.5px; line-height: 1.35; }
        h1 { font-size: 22px; margin: 2px 0 4px; letter-spacing: -1px; }
        h2 { font-size: 12px; margin: 12px 0 6px; page-break-after: avoid; }
        p { margin: 4px 0; }
        .brand { font-size: 16px; font-weight: bold; color: #6752bd; }
        .eyebrow { color: #6752bd; font-size: 8px; letter-spacing: 1px; text-transform: uppercase; }
        .muted { color: #716e83; }
        .header { border-bottom: 2px solid #6752bd; padding-bottom: 10px; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .metrics { margin: 10px 0; }
        .metrics td { width: 33.33%; background: #f4f2fa; padding: 6px 12px; border: 4px solid white; vertical-align: top; }
        .metrics strong { display: block; font-size: 14px; margin: 2px 0; }
        .metrics small { font-size: 8px; color: #716e83; }
        .positive { color: #23735d; }
        .negative { color: #b14f45; }
        .number { text-align: right; white-space: nowrap; }
        th { background: #eeebf6; color: #554973; font-size: 8px; text-align: left; padding: 6px; }
        .entries td, .categories td { padding: 5px 6px; border-bottom: 1px solid #eae7f0; vertical-align: top; overflow-wrap: break-word; word-wrap: break-word; }
        .categories td { padding: 4px 6px; }
        .entries tr:nth-child(even) { background: #faf9fc; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .tag { font-size: 8px; color: #716e83; }
        .bar-track { width: 490pt; height: 5px; background: #eeebf6; margin-top: 4px; }
        .bar { height: 5px; background: #9581cc; }
        .empty { padding: 28px; text-align: center; background: #f4f2fa; }
        .note { margin-top: 10px; font-size: 8px; color: #716e83; }
        .table-note { page-break-after: avoid; }
        .observation { white-space: pre-wrap; overflow-wrap: break-word; word-wrap: break-word; }
    </style>
</head>
<body>
    @php($money = fn ($value) => \App\Services\Money::format((int) $value))
    <div class="header">
        <div class="brand">habittos.</div>
        <div class="eyebrow">RELATÓRIO FINANCEIRO · {{ $monthLabel }}</div>
        <h1>Lançamentos do mês</h1>
        <p><strong>{{ $workspace->name }}</strong> · Ciclo de {{ $period['start']->format('d/m/Y') }} a {{ $period['end']->subDay()->format('d/m/Y') }}</p>
        <p class="muted">Emitido em {{ $generatedAt->format('d/m/Y \à\s H:i') }} · {{ $entries->count() }} lançamento(s) · {{ $pendingCount }} pendente(s)</p>
        @if ($filtered)
            <p><strong>Recorte aplicado:</strong> {{ $categoryLabels->isNotEmpty() ? 'Categorias: '.$categoryLabels->implode(', ').'. ' : '' }}{{ $search !== '' ? 'Busca: '.$search : '' }}</p>
        @endif
    </div>
    <table class="metrics">
        <tr>
            <td>RECEITAS<strong class="positive">{{ $money($income) }}</strong><small>Efetivadas e pendentes</small></td>
            <td>DESPESAS<strong class="negative">{{ $money($expenses) }}</strong><small>Efetivadas e pendentes</small></td>
            <td>INVESTIMENTOS LÍQUIDOS<strong>{{ $money($invested) }}</strong><small>Aportes menos retiradas no recorte</small></td>
        </tr>
        <tr>
            <td>RESULTADO EFETIVADO<strong class="{{ $balance < 0 ? 'negative' : 'positive' }}">{{ $money($balance) }}</strong><small>Movimentos efetivados, incluindo investimentos</small></td>
            <td>RESULTADO PROJETADO<strong class="{{ $projected < 0 ? 'negative' : 'positive' }}">{{ $money($projected) }}</strong><small>Receitas − despesas − investimentos</small></td>
            <td>LANÇAMENTOS<strong>{{ $entries->count() }}</strong><small>{{ $entries->count() - $pendingCount }} efetivado(s) · {{ $pendingCount }} pendente(s)</small></td>
        </tr>
    </table>
    <p class="note">Os indicadores consideram apenas os lançamentos exportados, sem descontar a reserva planejada. Aportes reduzem o resultado e retiradas o aumentam.</p>
    @if ($byCategory->isNotEmpty())
        <h2>Despesas por categoria</h2>
        <table class="categories">
            <thead><tr><th style="width: 70%">Categoria</th><th class="number">Total</th><th class="number">Participação</th></tr></thead>
            <tbody>
                @foreach ($byCategory as $category => $total)
                    @php($percentage = $expenses > 0 ? $total / $expenses * 100 : 0)
                    <tr>
                        <td>{{ $category }}<div class="bar-track"><div class="bar" style="width: {{ round(max(0, min(100, $percentage)) * 4.9, 2) }}pt"></div></div></td>
                        <td class="number">{{ $money($total) }}</td><td class="number">{{ number_format($percentage, 1, ',', '.') }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    <h2>Detalhamento dos lançamentos</h2>
    <p class="note table-note">Mais recentes primeiro. O saldo acumulado inclui todos os lançamentos do ciclo, inclusive pendentes, antes da busca e do filtro por categoria.</p>
    @if ($entries->isEmpty())
        <p class="empty">Nenhum lançamento encontrado neste período com os filtros informados.</p>
    @else
        <table class="entries">
            <thead><tr>
                <th style="width: 8%">Data</th><th style="width: 26%">Descrição</th><th style="width: 17%">Categoria</th>
                <th style="width: 11%">Tipo</th><th style="width: 10%">Status</th><th style="width: 13%" class="number">Movimento</th><th style="width: 15%" class="number">Saldo do ciclo</th>
            </tr></thead>
            <tbody>
                @foreach ($entries as $entry)
                    @php($movement = $report->movement($entry))
                    <tr>
                        <td>{{ $entry->date->format('d/m/Y') }}</td>
                        <td>{{ $entry->description }}
                            @if ($entry->is_fixed || $entry->is_installment)<div class="tag">{{ $entry->is_fixed ? 'Fixo' : '' }}{{ $entry->is_fixed && $entry->is_installment ? ' · ' : '' }}{{ $entry->is_installment ? 'Parcelado' : '' }}</div>@endif
                        </td>
                        <td>{{ $entry->category?->name ?? 'Sem categoria' }}</td>
                        <td>{{ \App\Enums\EntryType::from($entry->type)->label() }}</td>
                        <td>{{ $entry->paid ? 'Efetivado' : 'Pendente' }}</td>
                        <td class="number {{ $movement < 0 ? 'negative' : 'positive' }}">{{ $movement > 0 ? '+' : '' }}{{ $money($movement) }}</td>
                        <td class="number {{ $entryBalances[$entry->id]['after'] < 0 ? 'negative' : '' }}">{{ $money($entryBalances[$entry->id]['after']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($entries->contains(fn ($entry) => filled($entry->notes)))
            <h2>Observações dos lançamentos</h2>
            @foreach ($entries->filter(fn ($entry) => filled($entry->notes)) as $entry)
                <p class="table-note"><strong>{{ $entry->date->format('d/m/Y') }} · {{ $entry->description }}</strong></p>
                <p class="observation">{{ $entry->notes }}</p>
            @endforeach
        @endif
    @endif
</body>
</html>
