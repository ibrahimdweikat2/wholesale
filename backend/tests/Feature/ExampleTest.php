<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_api_answers_and_pages_of_this_host_go_to_the_react_app()
    {
        $this->get('/up')->assertOk();
        $this->getJson('/api/session')->assertOk();
        $this->get('/catalog?q=beads')->assertRedirect('http://localhost:5173/catalog?q=beads');
        $this->getJson('/api/does-not-exist')->assertNotFound();
    }
}
