<?php

namespace Tests\Feature;

use App\Models\PriceCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PriceCardTest — the price cards of a study: the list opens, a card
//  is saved for a unit (cost-plus, margin-on-price or a direct price),
//  the same unit cannot get two cards, the pricing numbers are checked,
//  the edit page opens with the saved card, an edit never changes which
//  unit the card belongs to, and delete removes it.
// ══════════════════════════════════════════════════════════════════
class PriceCardTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function project($company): int
    {
        return $this->insertRow('projects', [
            'company_id' => $company->id, 'name' => 'Palm',
            'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01',
            'duration_months' => 60, 'currency' => 'EGP', 'corporate_tax_rate' => 22.5,
        ]);
    }

    private function card(array $over = []): array
    {
        return array_merge([
            'unit_name' => 'Apartment A', 'floor_type_id' => null, 'project_type' => 'residential',
            'saleable_area_sqm' => 120, 'selling_structure' => 'per_floor',
            'pricing_method' => 'cost_plus',
            'construction_cost_per_sqm' => 10000, 'marketing_percent' => 2, 'sales_percent' => 2, 'admin_percent' => 1,
            'markup_percent' => 20,
        ], $over);
    }

    private function setUpStudy(): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);

        return [$company, $user, $this->project($company)];
    }

    public function test_the_list_opens_for_a_study(): void
    {
        [, $user, $id] = $this->setUpStudy();

        $this->actingAs($user)->get("/projects/{$id}/price-cards")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/PriceCards/Index')
                ->where('project.id', $id)->has('groups')->has('sectionStatus'));
    }

    public function test_the_new_card_page_opens_for_a_unit_and_asks_for_its_details(): void
    {
        [, $user, $id] = $this->setUpStudy();
        $query = http_build_query([
            'unit_name' => 'Apartment A', 'project_type' => 'residential',
            'saleable_area_sqm' => 120, 'selling_structure' => 'per_floor',
        ]);

        $this->actingAs($user)->get("/projects/{$id}/price-cards/create?{$query}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/PriceCards/Form')
                ->where('priceCard', null)->where('signature.unit_name', 'Apartment A')->has('coverage'));

        $this->actingAs($user)->get("/projects/{$id}/price-cards/create")->assertSessionHasErrors('unit_name');

        // the floor type is optional: leaving it out must open the page, not crash it
        $this->actingAs($user)->get("/projects/{$id}/price-cards/create?{$query}")->assertOk();
    }

    public function test_a_cost_plus_card_is_saved_for_the_study(): void
    {
        [, $user, $id] = $this->setUpStudy();

        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card())
            ->assertRedirect("/projects/{$id}/price-cards")->assertSessionHas('success');

        $this->assertDatabaseHas('price_cards', [
            'project_id' => $id, 'unit_name' => 'Apartment A', 'pricing_method' => 'cost_plus', 'markup_percent' => 20,
        ]);
    }

    public function test_the_other_two_pricing_methods_are_saved_too(): void
    {
        [, $user, $id] = $this->setUpStudy();

        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card([
            'unit_name' => 'Shop', 'pricing_method' => 'margin_on_price', 'margin_percent' => 25, 'markup_percent' => null,
        ]))->assertSessionHasNoErrors();
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card([
            'unit_name' => 'Office', 'pricing_method' => 'direct', 'manual_price_per_sqm' => 45000,
            'construction_cost_per_sqm' => null, 'marketing_percent' => null, 'sales_percent' => null, 'admin_percent' => null, 'markup_percent' => null,
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('price_cards', ['project_id' => $id, 'unit_name' => 'Shop', 'pricing_method' => 'margin_on_price']);
        $this->assertDatabaseHas('price_cards', ['project_id' => $id, 'unit_name' => 'Office', 'manual_price_per_sqm' => 45000]);
    }

    public function test_each_method_asks_for_its_own_numbers(): void
    {
        [, $user, $id] = $this->setUpStudy();

        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card(['markup_percent' => null]))
            ->assertSessionHasErrors('markup_percent');
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card(['pricing_method' => 'margin_on_price', 'margin_percent' => null]))
            ->assertSessionHasErrors('margin_percent');
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card(['pricing_method' => 'direct']))
            ->assertSessionHasErrors('manual_price_per_sqm');
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card(['construction_cost_per_sqm' => null]))
            ->assertSessionHasErrors('construction_cost_per_sqm');
        $this->assertSame(0, PriceCard::count());
    }

    public function test_wrong_numbers_and_unknown_choices_are_refused(): void
    {
        [, $user, $id] = $this->setUpStudy();

        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card(['pricing_method' => 'guess']))->assertSessionHasErrors('pricing_method');
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card(['selling_structure' => 'half']))->assertSessionHasErrors('selling_structure');
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card(['marketing_percent' => 150]))->assertSessionHasErrors('marketing_percent');
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card(['saleable_area_sqm' => 0]))->assertSessionHasErrors('saleable_area_sqm');
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card(['unit_name' => '']))->assertSessionHasErrors('unit_name');
        $this->assertSame(0, PriceCard::count());
    }

    public function test_the_same_unit_cannot_get_a_second_card(): void
    {
        [, $user, $id] = $this->setUpStudy();

        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card())->assertSessionHasNoErrors();
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card())->assertSessionHasErrors('unit_name');
        $this->assertSame(1, PriceCard::where('project_id', $id)->count());
    }

    public function test_the_edit_page_opens_with_the_saved_card_and_the_calculated_prices(): void
    {
        [, $user, $id] = $this->setUpStudy();
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card());
        $card = PriceCard::where('project_id', $id)->firstOrFail();

        $this->actingAs($user)->get("/projects/{$id}/price-cards/{$card->id}/edit")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/PriceCards/Form')
                ->where('priceCard.id', $card->id)->where('priceCard.pricing_method', 'cost_plus')
                ->has('priceCard.standard_price_per_sqm')->where('signature.unit_name', 'Apartment A'));
    }

    public function test_changing_a_card_never_moves_it_to_another_unit(): void
    {
        [, $user, $id] = $this->setUpStudy();
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card());
        $card = PriceCard::where('project_id', $id)->firstOrFail();

        $this->actingAs($user)->put("/projects/{$id}/price-cards/{$card->id}", $this->card([
            'unit_name' => 'Something Else', 'saleable_area_sqm' => 999, 'markup_percent' => 35,
        ]))->assertRedirect("/projects/{$id}/price-cards")->assertSessionHas('success');

        $fresh = $card->fresh();
        $this->assertEquals(35.0, $fresh->markup_percent);
        $this->assertSame('Apartment A', $fresh->unit_name);
        $this->assertEquals(120.0, $fresh->saleable_area_sqm);
    }

    public function test_a_card_can_be_deleted(): void
    {
        [, $user, $id] = $this->setUpStudy();
        $this->actingAs($user)->post("/projects/{$id}/price-cards", $this->card());
        $card = PriceCard::where('project_id', $id)->firstOrFail();

        $this->actingAs($user)->delete("/projects/{$id}/price-cards/{$card->id}")
            ->assertRedirect("/projects/{$id}/price-cards")->assertSessionHas('success');
        $this->assertNull(PriceCard::find($card->id));
    }

    public function test_a_card_of_another_study_cannot_be_used_through_this_one(): void
    {
        [$company, $user, $id] = $this->setUpStudy();
        $second = $this->project($company);
        $this->actingAs($user)->post("/projects/{$second}/price-cards", $this->card());
        $card = PriceCard::where('project_id', $second)->firstOrFail();

        $this->actingAs($user)->get("/projects/{$id}/price-cards/{$card->id}/edit")->assertNotFound();
        $this->actingAs($user)->put("/projects/{$id}/price-cards/{$card->id}", $this->card())->assertNotFound();
        $this->actingAs($user)->delete("/projects/{$id}/price-cards/{$card->id}")->assertNotFound();
        $this->assertNotNull(PriceCard::find($card->id));
    }
}
