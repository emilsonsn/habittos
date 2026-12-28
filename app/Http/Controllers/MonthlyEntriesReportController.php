<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use App\Services\MonthlyEntriesReport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MonthlyEntriesReportController extends Controller
{
    public function __invoke(Request $request, Workspace $workspace, MonthlyEntriesReport $report)
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'format' => ['required', Rule::in(['pdf', 'csv'])],
            'category' => ['sometimes', 'array', 'max:100'],
            'category.*' => ['bail', 'required', 'string', 'max:20', function ($attribute, $value, $fail) use ($workspace) {
                if ($value !== 'uncategorized' && (! ctype_digit($value) || ! $workspace->categories()->whereKey($value)->exists())) {
                    $fail('Selecione uma categoria deste ambiente.');
                }
            }],
            'search' => ['nullable', 'string', 'max:2000'],
        ]);
        $data = $report->data($workspace, $validated['month'], $validated['category'] ?? [], $validated['search'] ?? '');
        $filename = 'lancamentos-'.$workspace->id.'-'.$validated['month'].'.'.$validated['format'];
        $headers = ['Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff'];

        if ($validated['format'] === 'csv') {
            return response()->streamDownload(function () use ($report, $data) {
                $stream = fopen('php://output', 'w');
                $report->writeCsv($stream, $data);
                fclose($stream);
            }, $filename, $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response($report->pdf($data), 200, $headers + [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
