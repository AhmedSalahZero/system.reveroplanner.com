<?php

// ══════════════════════════════════════════════════════════════════
//  PriceAdjustmentFactorController
//
//  Price Factors of ONE STUDY: the prices its construction cost can follow (cement, steel, fuel, a
//  currency, or any Statistica series the company keeps). Each factor has its own base price, base
//  date and tolerance, so the same cement can start at 5,000 in one study and 7,000 in another.
//  Only the prices the user types in Statistica are used.
// ══════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\PriceAdjustmentFactor;
use App\Models\Project;
use App\Models\StatisticaSeries;
use App\Support\CompanyRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PriceAdjustmentFactorController extends Controller
{
    public function index(Request $request, Project $project): Response
    {
        $this->authorizeSameCompany($request, $project);
        $company = $request->activeCompany();

        $series = $company->statisticaSeries()->where('is_active', true)->orderBy('name')
            ->with('entries:id,series_id,entry_date,value')->get();

        $latest = fn (StatisticaSeries $s) => $s->entries->sortBy('entry_date')->last();

        $seriesOptions = $series->map(fn (StatisticaSeries $s) => [
            'id' => $s->id, 'name' => $s->name, 'unit' => $s->unit, 'color' => $s->color,
            'latest_value' => ($e = $latest($s)) ? (float) $e->value : null,
            'latest_date'  => $e ? $e->entry_date->format('Y-m-d') : null,
        ])->values();

        $factors = $project->priceAdjustmentFactors()->get()
            ->map(function (PriceAdjustmentFactor $f) use ($series) {
                $s = $f->statistica_series_id ? $series->firstWhere('id', $f->statistica_series_id) : null;
                $points = $s ? $s->entries->sortBy('entry_date')->map(fn ($e) => ['date' => $e->entry_date->format('Y-m-d'), 'value' => (float) $e->value])->values() : collect();
                $now = $points->last()['value'] ?? null;
                $change = ($now !== null && $f->base_price > 0) ? ($now - $f->base_price) / $f->base_price * 100 : null;

                return [
                    'id' => $f->id, 'name' => $f->name, 'unit' => $f->unit,
                    'statistica_series_id' => $f->statistica_series_id,
                    'series_name' => $s?->name, 'series_color' => $s?->color,
                    'base_price' => $f->base_price, 'base_date' => $f->base_date?->format('Y-m-d'),
                    'tolerance_percent' => $f->tolerance_percent,
                    'points' => $points->take(-240)->values(),
                    'price_now' => $now, 'change_percent' => $change === null ? null : round($change, 2),
                    // inside = no adjustment yet, outside = the full change counts
                    'status' => $change === null ? 'no_price' : (abs($change) > $f->tolerance_percent + 1e-9 ? 'adjusting' : 'inside'),
                ];
            })->values();

        return Inertia::render('Projects/PriceFactors/Index', [
            'project' => ['id' => $project->id, 'name' => $project->name, 'currency' => $project->currency],
            'factors' => $factors,
            'series'  => $seriesOptions,
            'sectionStatus' => [
                'study_info' => true, 'price_cards' => $project->priceCards()->exists(), 'sales_plan' => $project->salesPlans()->exists(),
 'rent_plan' => $project->rentPlans()->exists(),
                'construction' => $project->constructionPlans()->exists(), 'price_factors' => $factors->isNotEmpty(),
            ],
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        $data = $this->validated($request);
        $data['company_id'] = $project->company_id;
        $data['project_id'] = $project->id;
        $data['sort_order'] = (int) $project->priceAdjustmentFactors()->max('sort_order') + 1;

        PriceAdjustmentFactor::create($data);

        return redirect()->route('projects.price-factors.index', $project)->with('success', __('settings.price_factor_created', ['name' => $data['name']]));
    }

    public function update(Request $request, Project $project, PriceAdjustmentFactor $factor): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        abort_unless($factor->project_id === $project->id, 404);

        $factor->update($this->validated($request));

        return redirect()->route('projects.price-factors.index', $project)->with('success', __('settings.price_factor_updated', ['name' => $factor->name]));
    }

    public function destroy(Request $request, Project $project, PriceAdjustmentFactor $factor): RedirectResponse
    {
        $this->authorizeSameCompany($request, $project);
        abort_unless($factor->project_id === $project->id, 404);

        $name = $factor->name;
        $factor->delete();

        return redirect()->route('projects.price-factors.index', $project)->with('success', __('settings.price_factor_deleted', ['name' => $name]));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'                 => ['required', 'string', 'max:100'],
            'unit'                 => ['nullable', 'string', 'max:30'],
            'statistica_series_id' => ['required', 'integer', CompanyRules::exists('statistica_series')],
            'base_price'           => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'base_date'            => ['nullable', 'date'],
            'tolerance_percent'    => ['required', 'numeric', 'min:0', 'max:50'],
        ]);
        $data['unit'] = (string) ($data['unit'] ?? '');

        return $data;
    }

    private function authorizeSameCompany(Request $request, Project $project): void
    {
        abort_unless($project->company_id === $request->activeCompany()->id, 404);
    }
}
