<?php

namespace App\Support;

use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rule;

// A validation rule for "this id must exist AND belong to the company I am
// working in". Plain `exists:table,id` only proves the id exists somewhere —
// which would let one company point its records at another company's data.
class CompanyRules
{
    public static function exists(string $table): Exists
    {
        $company = request()->attributes->get('activeCompany');

        // No active company can only happen outside the company routes; match nothing.
        return Rule::exists($table, 'id')->where('company_id', $company?->id ?? 0);
    }
}
