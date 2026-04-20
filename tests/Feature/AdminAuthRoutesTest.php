<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdminAuthRoutesTest extends TestCase
{
    public function test_admin_login_page_is_reachable(): void
    {
        $this->get('/admin/login')->assertOk();
    }

    public function test_admin_password_reset_request_page_is_reachable(): void
    {
        $this->get('/admin/password-reset/request')->assertOk();
    }

    public function test_admin_profile_requires_authentication(): void
    {
        $this->get('/admin/profile')->assertRedirect();
    }
}
