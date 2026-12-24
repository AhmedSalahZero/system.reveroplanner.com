<?php

// ══════════════════════════════════════════════════════════════════
//  ProjectReportController
//
//  Reports: the whole study in one Excel file (Funding, Project Cash Flow, Project Results, Income Statement,
//  Balance Sheet, Valuation), Monthly / Quarterly / Annually, in English or Arabic. Built by ReportBuilder from the
//  same StudyService numbers as the screens. (The PDF report comes next.)
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectFunding;
use App\Services\QuickStudyBuilder;
use App\Services\ReportBuilder;
use App\Services\StudyService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectReportController extends Controller
{
    public function index(Request $request, Project $project): Response
    {
        $this->own($request, $project);

        return Inertia::render('Projects/Reports/Index', [
            'project' => [
                'id' => $project->id, 'name' => $project->name, 'currency' => $project->currency,
                'start_month' => $project->start_month?->format('Y-m'), 'duration_months' => (int) $project->duration_months,
                'setup_type' => $project->setup_type,
            ],
            'locale' => app()->getLocale() === 'ar' ? 'ar' : 'en',
            'fundingSaved' => ProjectFunding::where('project_id', $project->id)->exists(),
            'sectionStatus' => [
                'study_info'  => true,
                'land'        => $project->land()->exists() || $project->compoundLands()->exists(),
                'buildings'   => $project->buildings()->exists() || $project->compoundLands()->whereHas('buildings')->exists(),
                'price_cards' => $project->priceCards()->exists(),
                'sales_plan'  => $project->salesPlans()->exists(),
                'rent_plan'   => $project->rentPlans()->exists(),
                'funding'     => ProjectFunding::where('project_id', $project->id)->exists(),
            ],
        ]);
    }

    public function excel(Request $request, Project $project): StreamedResponse
    {
        $this->own($request, $project);

        $v = $request->validate([
            'view'     => ['nullable', 'in:' . implode(',', ReportBuilder::VIEWS)],
            'lang'     => ['nullable', 'in:en,ar'],
            'interest' => ['nullable', 'in:capitalise,expense'],
        ]);
        $view = $v['view'] ?? 'annual';
        $lang = $v['lang'] ?? 'en';
        $interest = $v['interest'] ?? 'capitalise';

        @set_time_limit(180);
        $data = self::studyData($project, $interest, ! $project->is_quick);
        $data['meta']['outdated'] = $project->is_quick && QuickStudyBuilder::isOutdated($project);
        $words = trans('reports', [], $lang);
        $bytes = ReportBuilder::workbook(ReportBuilder::sheets($data, $words, $view), $lang === 'ar');

        return response()->streamDownload(function () use ($bytes) {
            echo $bytes;
        }, self::fileName((string) $project->name, $view, $lang), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** Every statement of a study, ready for ReportBuilder. $full = false leaves out the Income Statement and the Balance Sheet (a quick study has neither). */
    public static function studyData(Project $project, string $interest = 'capitalise', bool $full = true): array
    {
        $f = StudyService::funding($project);
        $data = [
            'meta' => [
                'name' => (string) $project->name, 'currency' => (string) $project->currency,
                'start' => StudyService::startYm($project), 'months' => StudyService::months($project),
            ],
            'funding'   => $f,
            'cash_flow' => StudyService::cashFlow($project, null, $f),
            'results'   => StudyService::resultsStatement($project, null, $f),
            'valuation' => StudyService::valuation($project, null, $f),
            'interest'  => $interest,
        ];
        if ($full) {
            $data['income'] = StudyService::incomeStatement($project, null, $interest, $f);
            $data['balance'] = StudyService::balanceSheet($project, null, $interest);
        }

        return $data;
    }

    /** Letters, digits, spaces and . _ - only. */
    public static function fileName(string $name, string $view, string $lang): string
    {
        $clean = trim((string) preg_replace('/ {2,}/', ' ', (string) preg_replace('/[^\p{L}\p{N} ._-]+/u', '', $name)));

        return ($clean === '' ? 'Study' : $clean) . ' - REVERO report - ' . $view . ' - ' . $lang . '.xlsx';
    }

    private function own(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
