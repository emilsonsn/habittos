<div x-data @financial-month-changed.window="$refs.exportDialog.close()">
    <button type="button" class="button secondary" @click="$refs.exportDialog.showModal()" aria-haspopup="dialog">Exportar relatório</button>
    <dialog x-ref="exportDialog" class="app-dialog" wire:ignore.self aria-labelledby="export-report-title"
        @click="if ($event.target === $el) $el.close()">
        <div class="dialog-content form-stack">
            <div class="dialog-top">
                <div><span class="eyebrow">LANÇAMENTOS DO MÊS</span><h2 id="export-report-title">Exportar relatório</h2></div>
                <button type="button" class="icon-close" @click="$refs.exportDialog.close()" aria-label="Fechar exportação">×</button>
            </div>
            <p>Referência {{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month)->format('m/Y') }} · Ciclo de {{ $period['start']->format('d/m/Y') }} a {{ $period['end']->subDay()->format('d/m/Y') }}.</p>
            <p>{{ $entries->count() }} {{ $entries->count() === 1 ? 'lançamento será exportado' : 'lançamentos serão exportados' }}. A busca e as categorias selecionadas serão respeitadas.</p>
            <form method="GET" action="{{ route('finance.entries.report', $workspace) }}" class="form-stack finance-export-form">
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="search" value="{{ $entrySearch }}">
                @foreach ($categoryFilter as $categoryId)
                    <input type="hidden" name="category[]" value="{{ $categoryId }}">
                @endforeach
                <label for="export-report-format">Formato do arquivo
                    <select id="export-report-format" name="format">
                        <option value="pdf">PDF — relatório com indicadores</option>
                        <option value="csv">Excel (CSV) — planilha de lançamentos</option>
                    </select>
                </label>
                <p>O PDF inclui indicadores e despesas por categoria. O CSV inclui valores, status, saldo e observações em colunas para análise no Excel.</p>
                <div class="dialog-actions">
                    <button type="button" class="button secondary" @click="$refs.exportDialog.close()">Cancelar</button>
                    <button type="submit" class="button">Baixar relatório</button>
                </div>
            </form>
        </div>
    </dialog>
</div>
