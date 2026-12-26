<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DomainRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_domain_returns_custom_landing_page(): void
    {
        $this->get('http://zy4.test/')
            ->assertOk()
            ->assertSee('Hosting yang siap mengikuti ambisi');
    }

    public function test_account_domain_returns_custom_customer_panel_page(): void
    {
        $this->followingRedirects()->get('http://account.zy4.test/')
            ->assertOk()
            ->assertSee('Masuk ke akun');
    }

    public function test_pterodactyl_domain_is_not_served_by_the_custom_application(): void
    {
        $this->get('http://panel.zy4.test/')
            ->assertNotFound()
            ->assertSee('Domain tidak dikenali');
    }

    public function test_unconfigured_domain_does_not_show_application_pages(): void
    {
        $this->get('http://unknown.zy4.test/')
            ->assertNotFound()
            ->assertSee('Domain tidak dikenali');
    }
}
