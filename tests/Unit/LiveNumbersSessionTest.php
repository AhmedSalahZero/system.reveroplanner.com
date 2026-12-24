<?php

namespace Tests\Unit;

use App\Http\Middleware\StartSession;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;
use Tests\TestCase;

/**
 * A save is refused and leaves its reason in the session for the next page. The live numbers can come in between:
 * they must not use the reason up, must not write an older session over it, and must keep the session alive.
 */
class LiveNumbersSessionTest extends TestCase
{
    private ArraySessionHandler $kept;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kept = new ArraySessionHandler(120);
    }

    /** One request with its own copy of the session, as on a real server. */
    private function request(string $name, callable $inside): void
    {
        $manager = new class($this->app) extends SessionManager {
            public Store $store;

            public function driver($driver = null)
            {
                return $this->store;
            }
        };
        $manager->store = new Store('revero', $this->kept, str_repeat('a', 40));
        $request = Request::create('/x', 'POST', [], ['revero' => str_repeat('a', 40)]);
        $request->setRouteResolver(fn () => (new Route('POST', '/x', fn () => null))->name($name));
        (new StartSession($manager))->handle($request, function (Request $r) use ($inside) {
            $inside($r->session());

            return new Response('ok');
        });
    }

    private function refusedSave(): void
    {
        $this->request('projects.soft-costs.update', fn ($s) => $s->flash('errors', 'The amount must be at least 0.'));
    }

    private function reason(): ?string
    {
        $seen = null;
        $this->request('projects.soft-costs.edit', function ($s) use (&$seen) { $seen = $s->get('errors'); });

        return $seen;
    }

    public function test_the_next_page_shows_the_reason_and_only_once(): void
    {
        $this->refusedSave();
        $this->assertSame('The amount must be at least 0.', $this->reason());
        $this->assertNull($this->reason());
    }

    public function test_live_numbers_after_the_save_leave_the_reason(): void
    {
        $this->refusedSave();
        $this->request('projects.soft-costs.preview', fn () => null);
        $this->assertSame('The amount must be at least 0.', $this->reason());
    }

    public function test_live_numbers_that_started_before_the_save_do_not_write_over_it(): void
    {
        $this->request('home', fn ($s) => $s->put('active_company', 7));
        $this->request('projects.soft-costs.preview', fn () => $this->refusedSave());
        $this->assertSame('The amount must be at least 0.', $this->reason());
    }

    public function test_live_numbers_keep_the_session_alive(): void
    {
        $this->request('home', fn ($s) => $s->put('active_company', 7));
        $this->travel(100)->minutes();
        $this->request('projects.soft-costs.preview', fn () => null);
        $this->travel(100)->minutes();
        $kept = null;
        $this->request('home', function ($s) use (&$kept) { $kept = $s->get('active_company'); });
        $this->assertSame(7, $kept);
    }
}
