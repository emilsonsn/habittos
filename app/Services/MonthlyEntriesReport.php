<?php

namespace App\Services;

use App\Enums\EntryType;
use App\Models\Entry;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;

class MonthlyEntriesReport
{
    public function data(Workspace $workspace, string $month, array $categories = [], string $search = ''): array
    {
        $summary = app(FinancialSummary::class)->forMonth($workspace, $month);
        $entries = app(FilterEntries::class)->handle($summary['entries'], $categories, $search);
        $income = $entries->where('type', EntryType::Income->value)->sum('amount_cents');
        $expenses = $entries->where('type', EntryType::Expense->value)->sum('amount_cents');
        $invested = $entries->where('type', EntryType::Investment->value)->sum('amount_cents');
        $balance = $entries->where('paid', true)->sum(fn ($entry) => $this->movement($entry));

        return [
            'workspace' => $workspace,
            'month' => $month,
            'monthLabel' => CarbonImmutable::createFromFormat('!Y-m', $month)->locale('pt_BR')->translatedFormat('F \d\e Y'),
            'generatedAt' => now(config('app.timezone')),
            'period' => $summary['period'],
            'entries' => $entries,
            'entryBalances' => $summary['entryBalances'],
            'income' => $income,
            'expenses' => $expenses,
            'invested' => $invested,
            'balance' => $balance,
            'projected' => $income - $expenses - $invested,
            'pendingCount' => $entries->where('paid', false)->count(),
            'byCategory' => $entries->where('type', EntryType::Expense->value)
                ->groupBy(fn ($entry) => $entry->category?->name ?? 'Sem categoria')
                ->map(fn ($items) => $items->sum('amount_cents'))->sortDesc(),
            'categoryLabels' => $workspace->categories()->whereIn('id', array_filter($categories, fn ($id) => $id !== 'uncategorized'))->orderBy('name')->pluck('name')
                ->when(in_array('uncategorized', $categories, true), fn ($labels) => $labels->push('Sem categoria')),
            'filtered' => $categories !== [] || trim($search) !== '',
            'search' => trim($search),
        ];
    }

    public function movement(Entry $entry): int
    {
        return $entry->type === EntryType::Income->value ? $entry->amount_cents : -$entry->amount_cents;
    }

    public function pdf(array $data): string
    {
        $pdf = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'isFontSubsettingEnabled' => true,
        ]));
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml(view('finance.reports.monthly', $data + ['report' => $this])->render(), 'UTF-8');
        $pdf->render();
        $pdf->getCanvas()->page_text(36, 566, 'habittos | Lançamentos do mês                                      Página {PAGE_NUM} de {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 8, [0.4, 0.4, 0.5]);

        return $pdf->output();
    }

    /** UTF-8 com BOM, separador e valores decimais compatíveis com Excel em português. */
    public function writeCsv($stream, array $data): void
    {
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['Data', 'Descrição', 'Tipo', 'Categoria', 'Status', 'Fixo', 'Parcelado', 'Valor (R$)', 'Movimento no saldo (R$)', 'Saldo do ciclo (R$)', 'Observações', 'Ambiente', 'Mês de referência', 'Início do ciclo', 'Fim do ciclo'], ';', '"', '', "\r\n");
        foreach ($data['entries'] as $entry) {
            $text = fn (?string $value): string => preg_match('/^[\s\x{FEFF}]*[=+@\-]/u', $value ?? '') ? "'".$value : ($value ?? '');
            $decimal = fn (int $cents): string => number_format($cents / 100, 2, ',', '');
            fputcsv($stream, [
                $entry->date->format('d/m/Y'), $text($entry->description), EntryType::from($entry->type)->label(),
                $text($entry->category?->name ?? 'Sem categoria'), $entry->paid ? 'Efetivado' : 'Pendente',
                $entry->is_fixed ? 'Sim' : 'Não', $entry->is_installment ? 'Sim' : 'Não',
                $decimal($entry->amount_cents), $decimal($this->movement($entry)),
                $decimal($data['entryBalances'][$entry->id]['after']), $text($entry->notes),
                $text($data['workspace']->name), $data['month'], $data['period']['start']->format('d/m/Y'),
                $data['period']['end']->subDay()->format('d/m/Y'),
            ], ';', '"', '', "\r\n");
        }
    }
}
