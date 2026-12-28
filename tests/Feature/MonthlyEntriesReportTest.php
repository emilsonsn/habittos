<?php

namespace Tests\Feature;

use App\Livewire\FinanceDashboard;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CreateWorkspace;
use App\Services\MonthlyEntriesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MonthlyEntriesReportTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(): Workspace
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return app(CreateWorkspace::class)->handle($user, 'Casa');
    }

    public function test_report_respects_cycle_workspace_filters_and_full_running_balance(): void
    {
        $workspace = $this->workspace();
        $category = $workspace->categories()->where('type', 'expense')->firstOrFail();
        $workspace->budgets()->create(['month' => '2026-10', 'starts_on' => '2026-10-05']);
        $workspace->budgets()->create(['month' => '2026-11', 'starts_on' => '2026-11-03']);
        foreach ([['Salário', 'income', 500000, '2026-10-05', true], ['Aporte', 'investment', 50000, '2026-10-10', true], ['Retirada', 'investment', -10000, '2026-10-10', false]] as [$description, $type, $amount, $date, $paid]) {
            $workspace->entries()->create(['description' => $description, 'type' => $type, 'amount_cents' => $amount, 'date' => $date, 'paid' => $paid]);
        }
        $entry = $workspace->entries()->create(['description' => 'Consulta médica', 'type' => 'expense', 'amount_cents' => 30000, 'date' => '2026-11-02', 'category_id' => $category->id, 'notes' => 'Sessão de revisão', 'paid' => false]);
        foreach (['2026-10-04', '2026-11-03'] as $date) {
            $workspace->entries()->create(['description' => 'Fora do ciclo', 'type' => 'income', 'amount_cents' => 999999, 'date' => $date]);
        }
        $other = app(CreateWorkspace::class)->handle(auth()->user(), 'Outro');
        $other->entries()->create(['description' => 'Privado', 'type' => 'income', 'amount_cents' => 999999, 'date' => '2026-10-10']);

        $report = app(MonthlyEntriesReport::class);
        $data = $report->data($workspace, '2026-10');
        $this->assertSame(4, $data['entries']->count());
        $this->assertSame(500000, $data['income']);
        $this->assertSame(30000, $data['expenses']);
        $this->assertSame(40000, $data['invested']);
        $this->assertSame(450000, $data['balance']);
        $this->assertSame(430000, $data['projected']);
        $this->assertSame(2, $data['pendingCount']);

        $filtered = $report->data($workspace, '2026-10', [(string) $category->id], '  SESSAO DE REVISAO ');
        $this->assertSame([$entry->id], $filtered['entries']->modelKeys());
        $this->assertSame(30000, $filtered['expenses']);
        $this->assertSame(-30000, $filtered['projected']);
        $this->assertSame(430000, $filtered['entryBalances'][$entry->id]['after']);
        $this->assertSame([$category->name => 30000], $filtered['byCategory']->all());

        $this->get(route('finance.entries.report', [$workspace, 'month' => '2026-10', 'format' => 'csv', 'category' => [(string) $category->id], 'search' => 'consulta med']))
            ->assertOk()->assertDownload('lancamentos-'.$workspace->id.'-2026-10.csv')
            ->assertStreamedContent("\xEF\xBB\xBF".$this->csv([
                ['Data', 'Descrição', 'Tipo', 'Categoria', 'Status', 'Fixo', 'Parcelado', 'Valor (R$)', 'Movimento no saldo (R$)', 'Saldo do ciclo (R$)', 'Observações', 'Ambiente', 'Mês de referência', 'Início do ciclo', 'Fim do ciclo'],
                ['02/11/2026', 'Consulta médica', 'Despesa', $category->name, 'Pendente', 'Não', 'Não', '300,00', '-300,00', '4300,00', 'Sessão de revisão', 'Casa', '2026-10', '05/10/2026', '02/11/2026'],
            ]));
    }

    private function csv(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($stream, $row, ';', '"', '', "\r\n");
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return $content;
    }

    public function test_csv_round_trips_text_and_neutralizes_formulas_without_changing_numeric_values(): void
    {
        $workspace = $this->workspace();
        $workspace->update(['name' => '+Ambiente']);
        $category = $workspace->categories()->create(['name' => '@Categoria', 'type' => 'investment']);
        $workspace->entries()->create(['description' => ' =HYPERLINK("url"); ação', 'type' => 'investment', 'category_id' => $category->id, 'amount_cents' => -12345, 'date' => '2026-10-10', 'notes' => "\t+fórmula\nOutra linha; com \"aspas\"", 'is_fixed' => true, 'is_installment' => true]);
        $response = $this->get(route('finance.entries.report', [$workspace, 'month' => '2026-10', 'format' => 'csv']))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, substr($content, 3));
        rewind($stream);
        fgetcsv($stream, 0, ';', '"', '');
        $row = fgetcsv($stream, 0, ';', '"', '');
        fclose($stream);
        $this->assertSame("' =HYPERLINK(\"url\"); ação", $row[1]);
        $this->assertSame("'@Categoria", $row[3]);
        $this->assertSame(['Sim', 'Sim', '-123,45', '123,45', '123,45'], array_slice($row, 5, 5));
        $this->assertSame("'\t+fórmula\nOutra linha; com \"aspas\"", $row[10]);
        $this->assertSame("'+Ambiente", $row[11]);
    }

    public function test_pdf_is_a_real_attachment_and_empty_reports_are_supported(): void
    {
        $workspace = $this->workspace();
        $response = $this->get(route('finance.entries.report', [$workspace, 'month' => '2026-10', 'format' => 'pdf']))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('lancamentos-'.$workspace->id.'-2026-10.pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('%%EOF', $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get(route('finance.entries.report', [$workspace, 'month' => '2026-10', 'format' => 'csv']))->assertOk();
        $this->assertDatabaseCount('entries', 0);
        $this->assertDatabaseCount('budgets', 0);
    }

    public function test_pdf_template_escapes_user_content_and_documents_filtered_totals(): void
    {
        $workspace = $this->workspace();
        $workspace->entries()->create(['description' => '<script>alert(1)</script>', 'type' => 'income', 'amount_cents' => 10000, 'date' => '2026-10-10', 'notes' => '<img src="file:///etc/passwd">']);
        $report = app(MonthlyEntriesReport::class);
        $html = view('finance.reports.monthly', $report->data($workspace, '2026-10', [], 'script') + ['report' => $report])->render();
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src=', $html);
        $this->assertStringContainsString('Recorte aplicado:', $html);
        $this->assertStringContainsString('R$ 100,00', $html);
        $this->assertStringContainsString('antes da busca e do filtro', $html);
    }

    public function test_exports_require_membership_and_finance_view_but_no_write_permission(): void
    {
        $workspace = $this->workspace();
        $reader = User::factory()->create();
        $workspace->members()->attach($reader, ['permissions' => ['finance.view']]);
        $this->actingAs($reader);
        $url = route('finance.entries.report', [$workspace, 'month' => '2026-10', 'format' => 'csv']);
        $this->get($url)->assertOk();
        $this->get(route('finance.entries', $workspace))->assertOk()->assertSee('Exportar relatório')->assertDontSee('Novo lançamento');
        $workspace->members()->updateExistingPivot($reader->id, ['permissions' => []]);
        $this->get($url)->assertForbidden();
        $workspace->members()->detach($reader);
        app(CreateWorkspace::class)->handle($reader, 'Outro');
        $this->get($url)->assertNotFound();
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_invalid_export_inputs_and_foreign_categories_are_rejected(): void
    {
        $workspace = $this->workspace();
        $other = app(CreateWorkspace::class)->handle(auth()->user(), 'Outro');
        $category = $other->categories()->firstOrFail();
        $url = route('finance.entries.report', $workspace);
        foreach ([['month' => '2026-13'], ['format' => 'xlsx'], ['category' => 'invalid'], ['category' => [(string) $category->id]], ['category' => ['1 OR 1=1']], ['search' => ['invalid']]] as $invalid) {
            $this->get($url.'?'.http_build_query($invalid + ['month' => '2026-10', 'format' => 'csv']))
                ->assertRedirect()->assertSessionHasErrors(array_key_first($invalid) === 'category' && is_array($invalid['category']) ? 'category.0' : array_key_first($invalid));
        }
        $this->get($url)->assertRedirect()->assertSessionHasErrors(['month', 'format']);
    }

    public function test_export_form_tracks_livewire_month_search_and_category_selection(): void
    {
        $workspace = $this->workspace();
        $component = Livewire::test(FinanceDashboard::class, ['workspaceId' => $workspace->id, 'month' => '2026-10', 'section' => 'entries'])
            ->assertSee('Exportar relatório')->assertSee('Excel (CSV)')
            ->set('entrySearch', 'Pesquisa atual')->set('categoryFilter', ['uncategorized'])
            ->call('openMonth', '2026-11');
        $html = $component->html();
        $this->assertStringContainsString('name="month" value="2026-11"', $html);
        $this->assertStringContainsString('name="search" value="Pesquisa atual"', $html);
        $this->assertStringContainsString('name="category[]" value="uncategorized"', $html);
        $this->assertStringContainsString('0 lançamentos serão exportados', $html);
    }
}
