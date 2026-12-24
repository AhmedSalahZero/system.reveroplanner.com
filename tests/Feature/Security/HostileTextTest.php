<?php

namespace Tests\Feature\Security;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\BuildsGoldenStudy;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  A person types a formula or a script as the name of a study or of a flat. Someone else opens the Excel file,
//  the page or the email: they must read it as text, never run it.
// ══════════════════════════════════════════════════════════════════
class HostileTextTest extends TestCase
{
    use BuildsGoldenStudy, RefreshDatabase;

    private const FORMULA = '=1+1';

    private const LINK = '=HYPERLINK("http://evil.test","open")';

    private const SCRIPT = '<script>alert("x")</script>';

    private function study(): int
    {
        $this->goldenAccount();
        $id = $this->saveStudy(['name' => self::FORMULA, 'start_month' => '2026-01']);
        $this->saveLand($id, 1000, 1000000);
        $this->saveProperty($id, [[self::LINK, 10, 100], [self::SCRIPT, 5, 100]]);
        $this->savePrice($id, self::LINK, 100, 20000);
        $this->savePrice($id, self::SCRIPT, 100, 20000);
        $this->saveSales($id, ['sales_period_months' => 6]);

        return $id;
    }

    /** Every cell of a downloaded workbook: [value, type]. */
    private function cells(string $url): array
    {
        $response = $this->get($url)->assertOk();
        $this->assertMatchesRegularExpression('/^attachment; filename="?[^"\r\n]+"?(; filename\*=\S+)?$/', $response->headers->get('Content-Disposition'));
        $path = tempnam(sys_get_temp_dir(), 'revero');
        file_put_contents($path, $response->streamedContent());
        $out = [];
        foreach (IOFactory::load($path)->getAllSheets() as $sheet) {
            foreach ($sheet->getCoordinates() as $at) {
                $out[] = [$sheet->getCell($at)->getValue(), $sheet->getCell($at)->getDataType()];
            }
        }
        unlink($path);

        return $out;
    }

    public function test_the_excel_files_show_a_typed_formula_as_text(): void
    {
        $id = $this->study();
        foreach ([self::FORMULA, self::LINK, self::SCRIPT, '@SUM(1+1)'] as $name) {
            DB::table('projects')->where('id', $id)->update(['name' => $name]);
            foreach ([route('projects.reports.excel', $id), route('projects.reports.excel', [$id, 'lang' => 'ar']),
                route('projects.sales-plan.excel', [$id, 'schedule']), route('projects.sales-plan.excel', [$id, 'collections'])] as $url) {
                $cells = $this->cells($url);
                $this->assertSame([], array_filter($cells, fn ($c) => $c[1] === DataType::TYPE_FORMULA), "$name $url");
                $this->assertStringContainsString($name, implode("\n", array_map(fn ($c) => (string) $c[0], $cells)), $url);
            }
        }
    }

    public function test_a_script_in_a_name_never_reaches_a_page_as_html(): void
    {
        $id = $this->study();
        foreach (['projects.sales-plan.edit', 'projects.price-cards.index', 'projects.results-statement.edit', 'projects.buildings.index'] as $route) {
            if (\Illuminate\Support\Facades\Route::has($route)) {
                $this->assertStringNotContainsString(self::SCRIPT, $this->get(route($route, $id))->assertOk()->getContent(), $route);
            }
        }
        $this->assertStringContainsString('alert(', $this->get(route('projects.sales-plan.edit', $id))->getContent());       // it is there, as text
    }

    public function test_a_script_in_a_persons_name_is_text_in_the_emails(): void
    {
        $user = $this->makeUser('user', $this->makeCompany());
        $user->update(['name' => self::SCRIPT]);
        foreach (['en', 'ar'] as $language) {
            $user->update(['language' => $language]);
            foreach ([new ResetPasswordNotification('token'), new VerifyEmailCodeNotification('123456')] as $mail) {
                $html = (string) $mail->toMail($user->fresh())->render();
                $this->assertStringNotContainsString('<script>', $html);
                $this->assertStringContainsString('&lt;script&gt;', $html);
            }
        }
    }

    public function test_the_reset_link_always_points_at_this_site(): void
    {
        config(['queue.default' => 'database']);
        $user = $this->makeUser('user', $this->makeCompany());
        $this->post('http://evil.test/forgot-password', ['email' => $user->email]);     // someone else asks, under a name of their own
        $waiting = DB::table('jobs')->pluck('payload')->implode('');
        $this->assertStringContainsString('ResetPasswordNotification', $waiting);       // the link is written later, by the queue worker, from APP_URL
        $this->assertStringNotContainsString('evil.test', $waiting);

        $html = (string) (new ResetPasswordNotification('token'))->toMail($user)->render();
        $this->assertStringContainsString('/reset-password/token', $html);
    }
}
