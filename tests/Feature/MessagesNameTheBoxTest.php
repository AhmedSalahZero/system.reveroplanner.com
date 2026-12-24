<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

// A refused box is called by the name a person knows: "The amount field is required", not "expenses.0.amount".
class MessagesNameTheBoxTest extends TestCase
{
    public function test_every_box_the_server_can_refuse_has_a_name_in_both_languages(): void
    {
        $boxes = [];
        foreach (json_decode((string) file_get_contents(__DIR__ . '/../Fixtures/refusals.json'), true) as $form) {
            $boxes += $form;
        }
        $this->assertGreaterThan(100, count($boxes));
        $bad = [];
        foreach (['en' => '/[._]\w|\bid\b|sqm|pct/', 'ar' => '/[a-z]/i'] as $language => $technical) {
            app()->setLocale($language);
            foreach (array_keys($boxes) as $box) {
                $message = Validator::make([], [$box => 'required'])->errors()->first();
                if (preg_match($technical, $message)) {
                    $bad[] = "$language $box: $message";
                }
            }
        }
        $this->assertSame([], $bad);
    }

    public function test_a_plan_that_was_not_chosen_is_asked_for_in_plain_words(): void
    {
        // Setup Expenses checks the whole list at once, Land Cost one land at a time
        $list = fn () => Validator::make(['expenses' => [['payment_mode' => 'installments']]], ['expenses.*.installment_plan_id' => 'required_if:expenses.*.payment_mode,installments'])->errors()->first();
        $one = fn () => Validator::make(['payment_mode' => 'installments'], ['installment_plan_id' => 'required_if:payment_mode,installments'])->errors()->first();
        foreach (['en' => 'Choose an installment plan.', 'ar' => 'اختر خطة التقسيط.'] as $language => $words) {
            app()->setLocale($language);
            $this->assertSame([$words, $words], [$list(), $one()]);
        }
    }
}
