<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /** The home address sends a visitor who is not signed in to the login page. */
    public function test_a_visitor_is_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
    }
}
