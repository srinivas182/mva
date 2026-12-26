<?php

namespace Tests;

use App\Models\AppSetting;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        AppSetting::forgetMemo(); // each test starts with a fresh database

        // Front-end assets are built in their own CI job; PHP tests should not need a Vite manifest.
        $this->withoutVite();
    }
}
