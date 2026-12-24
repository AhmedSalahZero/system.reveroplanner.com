<?php

namespace App\Support;

use App\Models\Company;
use App\Models\ConstructionActivity;
use App\Models\FloorType;
use App\Models\GovernmentalExpenseType;
use App\Models\PropertyType;
use App\Models\ServiceType;

// ══════════════════════════════════════════════════════════════════
//  CompanyDefaults
//
//  The starting lists every company gets. They are ordinary rows the
//  company owns: it can rename, delete or add to them in Settings.
//  They are copied in once when a company is created, and added to
//  the companies that already exist by a migration (names the company
//  already has are never repeated or changed).
//
//  Governmental & Setup Expenses — ONLY government / authority items,
//  taken from the Egyptian and Saudi fee lists of the planner. Fees
//  that are not government items (brokerage, marketing, consultants,
//  accountants, insurance) belong to Soft or Other Expenses instead.
//
//  Construction Activities — the seven divisions the planner builds
//  its construction cost from.
//
//  Service & Common Area types — the names offered for roads, gates,
//  fence, clubhouse … in a Construction plan.
//
//  Floor Types — the kinds of floor a property is built from (basement,
//  ground floor, repeating floor …). Property Types — what a unit is inside
//  its use (Apartment, Studio under Residential; Shop, Showroom under Commercial).
//  Both lists are shared by the Property Bank and every study.
// ══════════════════════════════════════════════════════════════════
class CompanyDefaults
{
    public const GOVERNMENTAL = [
        'Land registration & notarisation',
        'Real estate transaction tax',
        'Building permit & licences',
        'Municipality permit',
        'Drawings & plans approval',
        'Utility connections',
        'Water meter',
        'Electricity meter',
        'Unit separation & occupancy certificate',
        'Off-plan sale registration setup',
        'Off-plan sale registration',
    ];

    public const ACTIVITIES = [
        'Site works & infrastructure',
        'Structure',
        'Masonry',
        'Finishing',
        'MEP',
        'Landscape',
        'Other',
    ];

    public const SERVICE_TYPES = [
        'Roads',
        'Landscape & green areas',
        'Clubhouse',
        'Mosque',
        'Gates',
        'Fence',
        'Parking',
        'Security & guard rooms',
        'Utilities',
        'Other',
    ];

    public const FLOOR_TYPES = [
        'Basement',
        'Podium',
        'Mezzanine',
        'Ground Floor',
        'Repeating Floor',
        'Service Floor',
        'Roof Floor',
    ];

    /** @var array<string, list<string>> */
    public const PROPERTY_TYPES = [
        'residential' => ['Apartment', 'Studio', 'Duplex', 'Penthouse', 'Townhouse', 'Twin House', 'Villa', 'Chalet'],
        'commercial' => ['Shop', 'Showroom', 'Kiosk', 'Restaurant & cafe', 'Supermarket', 'Anchor store'],
        'administrative' => ['Office', 'Open-plan office', 'Business suite', 'Bank branch'],
        'medical' => ['Clinic', 'Medical suite', 'Pharmacy', 'Laboratory', 'Diagnostic centre'],
    ];

    /** Add whatever default is missing to one company. Safe to run twice. */
    public static function seed(Company $company): void
    {
        self::fill(
            GovernmentalExpenseType::withTrashed()->where('company_id', $company->id)->pluck('name')->all(),
            self::GOVERNMENTAL,
            fn (string $name, int $order) => GovernmentalExpenseType::create(['company_id' => $company->id, 'name' => $name, 'sort_order' => $order]),
        );

        self::fill(
            ConstructionActivity::withTrashed()->where('company_id', $company->id)->pluck('name')->all(),
            self::ACTIVITIES,
            fn (string $name, int $order) => ConstructionActivity::create(['company_id' => $company->id, 'name' => $name, 'sort_order' => $order]),
        );

        self::fill(
            ServiceType::withTrashed()->where('company_id', $company->id)->pluck('name')->all(),
            self::SERVICE_TYPES,
            fn (string $name, int $order) => ServiceType::create(['company_id' => $company->id, 'name' => $name, 'sort_order' => $order]),
        );

        self::fill(
            FloorType::withTrashed()->where('company_id', $company->id)->pluck('name')->all(),
            self::FLOOR_TYPES,
            fn (string $name, int $order) => FloorType::create(['company_id' => $company->id, 'name' => $name, 'sort_order' => $order]),
        );

        foreach (self::PROPERTY_TYPES as $category => $names) {
            self::fill(
                PropertyType::withTrashed()->where('company_id', $company->id)->where('category', $category)->pluck('name')->all(),
                $names,
                fn (string $name, int $order) => PropertyType::create(['company_id' => $company->id, 'category' => $category, 'name' => $name, 'sort_order' => $order]),
            );
        }
    }

    /** Add the missing defaults to every company that exists. */
    public static function seedAll(): void
    {
        Company::query()->each(fn (Company $company) => self::seed($company));
    }

    private static function fill(array $have, array $defaults, callable $make): void
    {
        $have = array_map('mb_strtolower', $have);

        foreach ($defaults as $i => $name) {
            // A name the company already has (or deleted on purpose) is left alone.
            if (! in_array(mb_strtolower($name), $have, true)) {
                $make($name, $i + 1);
            }
        }
    }
}
