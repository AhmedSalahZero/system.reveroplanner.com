<?php

namespace Tests\Feature;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  The two emails REVERO sends, "forgot password" and "verification code", as the person reads them.
//  A text that has no translation shows as its own name, such as emails.reset_password.heading.
// ══════════════════════════════════════════════════════════════════
class EmailTextTest extends TestCase
{
    use MakesAccounts, RefreshDatabase;

    /** @return list<string> the raw names shown in one email, subject included */
    private function rawNames(object $mail, string $language): array
    {
        $user = $this->makeUser('user', $this->makeCompany());
        $user->update(['language' => $language]);
        $message = $mail->toMail($user->fresh());
        $html = (string) $message->render();
        preg_match_all('/\bemails(\.[a-z_]+)+|:(name|count)\b/', $message->subject . "\n" . strip_tags(preg_replace('/<(style|title)>.*?<\/\1>/s', '', $html)), $found);

        return $found[0];
    }

    public function test_the_forgot_password_email_is_written_in_words(): void
    {
        foreach (['en', 'ar'] as $language) {
            $raw = $this->rawNames(new ResetPasswordNotification('token'), $language);
            $this->assertSame([], $raw);
        }
    }

    public function test_the_verification_code_email_is_written_in_words(): void
    {
        foreach (['en', 'ar'] as $language) {
            $raw = $this->rawNames(new VerifyEmailCodeNotification('123456'), $language);
            $this->assertSame([], $raw);
        }
    }

    public function test_the_code_and_the_link_are_in_the_emails(): void
    {
        $user = $this->makeUser('user', $this->makeCompany());
        $this->assertStringContainsString('123456', (string) (new VerifyEmailCodeNotification('123456'))->toMail($user)->render());
        $this->assertStringContainsString('/reset-password/token', (string) (new ResetPasswordNotification('token'))->toMail($user)->render());
    }

    /** The whole email in the language of the account, from its subject to its direction, whatever language the server speaks at that moment. */
    public function test_each_email_is_in_the_language_of_the_person(): void
    {
        $user = $this->makeUser('user', $this->makeCompany());
        foreach (['en' => 'ltr', 'ar' => 'rtl'] as $language => $direction) {
            $user->forceFill(['language' => $language, 'name' => 'X'])->save();
            app()->setLocale($language === 'en' ? 'ar' : 'en');
            foreach ([new ResetPasswordNotification('token'), new VerifyEmailCodeNotification('123456')] as $mail) {
                $message = $mail->toMail($user->fresh());
                $html = (string) $message->render();
                $this->assertStringContainsString("<html lang=\"$language\" dir=\"$direction\">", $html);
                $text = $message->subject . strip_tags(preg_replace('/<(style|title)>.*?<\/\1>/s', '', $html));
                $this->assertSame($language === 'ar', (bool) preg_match('/\p{Arabic}/u', $text));
                // English words left in the Arabic email, the product's name and the address apart
                preg_match_all('/[A-Za-z]{3,}/', preg_replace('~https?://\S+~', '', $text), $words);
                $language === 'en' ?: $this->assertSame([], array_values(array_diff(array_unique($words[0]), ['REVERO', ...explode(' ', (string) config('app.name'))])));
            }
        }
    }

    /** Gmail can drop the whole <style> block. The email then arrives as plain text with a bare link, so its look is written on the elements. */
    public function test_the_look_of_the_emails_does_not_need_the_style_block(): void
    {
        $user = $this->makeUser('user', $this->makeCompany());
        foreach (['en' => 'left', 'ar' => 'right'] as $language => $side) {
            $user->forceFill(['language' => $language])->save();
            foreach ([new ResetPasswordNotification('token'), new VerifyEmailCodeNotification('123456')] as $mail) {
                $page = new \DOMDocument;
                @$page->loadHTML('<?xml encoding="utf-8"?>' . preg_replace('~<style.*?</style>~s', '', (string) $mail->toMail($user->fresh())->render()));
                $find = new \DOMXPath($page);
                foreach ($find->query('//h1 | //p | //a | //img') as $element) {
                    $this->assertNotSame('', $element->getAttribute('style'), $page->saveHTML($element));
                }
                foreach ($find->query('//h1 | //p') as $text) {
                    $this->assertStringContainsString("text-align:$side", $text->getAttribute('style'));
                }
                $this->assertGreaterThan(0, $find->query('//img[@alt="REVERO"]')->length);
                if ($mail instanceof ResetPasswordNotification) {
                    $button = $find->query('//td[@bgcolor]/a')->item(0);
                    $this->assertStringContainsString('/reset-password/token', $button?->getAttribute('href') ?? '');
                    $this->assertMatchesRegularExpression('/background:#[0-9a-f]{6}.*color:#ffffff/i', $button->getAttribute('style'));
                }
            }
        }
    }

    /** What the emails promise is what the server does. */
    public function test_the_minutes_in_the_emails_are_the_real_ones(): void
    {
        $user = $this->makeUser('user', $this->makeCompany());
        $text = fn (object $mail) => strip_tags((string) $mail->toMail($user)->render());
        config(['auth.passwords.users.expire' => 45, 'auth_verification.expires_minutes' => 20]);
        $this->assertMatchesRegularExpression('/\b45\b/', $text(new ResetPasswordNotification('token')));
        $this->assertMatchesRegularExpression('/\b20\b/', $text(new VerifyEmailCodeNotification('123456')));

        $service = app(\App\Services\Auth\EmailVerificationService::class);
        \Illuminate\Support\Facades\Notification::fake();
        $user->forceFill(['email_verified_at' => null])->save();
        $service->issueAndSend($user);
        $code = null;
        \Illuminate\Support\Facades\Notification::assertSentTo($user, VerifyEmailCodeNotification::class, function ($n) use (&$code) {
            $code = (fn () => $this->plainCode)->call($n);

            return true;
        });
        $this->travel(21)->minutes();
        try {
            $service->verify($user, $code);
            $this->fail('a code older than the email says was accepted');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertNull($user->fresh()->email_verified_at);
        }
        $this->travel(-2)->minutes();
        $service->verify($user, $code);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    /** "Forgot password" waits in the queue: without a running worker nobody receives it (server checklist). */
    public function test_the_forgot_password_email_goes_through_the_queue(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $user = $this->makeUser('user', $this->makeCompany());
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();
        \Illuminate\Support\Facades\Queue::assertPushed(\Illuminate\Notifications\SendQueuedNotifications::class, 1);
    }
}
