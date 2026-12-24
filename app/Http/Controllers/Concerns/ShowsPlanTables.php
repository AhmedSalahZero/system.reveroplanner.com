<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Project;
use App\Services\PlanTables;
use App\Support\XlsxWriter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The schedule and collections tables shared by the Sales Plan and the Rent Plan. */
trait ShowsPlanTables
{
    private function planTable(Request $request, Project $project, string $kind, string $report): array
    {
        return PlanTables::table($project, $kind, $report, (string) $request->query('scope', 'all'), (string) $request->query('view', 'yearly'));
    }

    private function planTableExcel(Request $request, Project $project, string $kind, string $report): StreamedResponse
    {
        abort_unless(in_array($report, ['schedule', 'collections'], true), 404);
        $lang = $request->query('lang') === 'ar' ? 'ar' : 'en';
        $words = trans('tables', [], $lang);
        $table = $this->planTable($request, $project, $kind, $report);
        $title = $words["{$kind}_{$report}"];
        $scope = collect($table['scopes'])->firstWhere('value', $table['scope'])['label'] ?? $words['whole_study'];

        $x = new XlsxWriter();
        $s = $x->sheet($title, $lang === 'ar');
        $last = count($table['columns']) + 1;
        $s->set(1, 1, $title, 'title')->merge(1, 1, 1, $last)->height(1, 28);
        $s->set(2, 1, implode(' · ', [$project->name, $scope, $words[$table['view']], $project->currency]), 'subtitle')->merge(2, 1, 2, $last);
        $s->set(4, 1, $words['period'], 'header_l');
        foreach ($table['columns'] as $i => $c) {
            $s->set(4, $i + 2, $words[$c], 'header');
        }
        $r = 5;
        foreach ($table['rows'] as $row) {
            $s->set($r, 1, $row['period'], 'label');
            foreach ($table['columns'] as $i => $c) {
                $s->set($r, $i + 2, (float) $row['values'][$c], 'num');
            }
            $r++;
        }
        $s->set($r, 1, $words['total'], 'label_tot');
        foreach ($table['columns'] as $i => $c) {
            $s->set($r, $i + 2, $table['total'][$c] === null ? '' : (float) $table['total'][$c], 'num_tot');
        }
        $s->widths([1 => 16] + array_fill(2, count($table['columns']), 20));
        $bytes = $x->toString();

        $name = trim((string) preg_replace('/[^\p{L}\p{N} ._-]+/u', '', $title . ' - ' . $project->name)) . '.xlsx';

        return response()->streamDownload(function () use ($bytes) {
            echo $bytes;
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
