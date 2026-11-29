<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_site_address_leads_a_guest_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/wells/login');
        $this->get('/login')->assertRedirect('/wells/login');
        $this->get('/wells')->assertRedirect('/wells/login');
    }
}
