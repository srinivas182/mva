<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Front-end assets are built in their own CI job; PHP tests should not need a Vite manifest.
        $this->withoutVite();
    }
}
