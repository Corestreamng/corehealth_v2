<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (function_exists('forgetAppSettingsCache')) {
            forgetAppSettingsCache();
        }
    }

    protected function tearDown(): void
    {
        if (function_exists('forgetAppSettingsCache')) {
            forgetAppSettingsCache();
        }

        parent::tearDown();
    }
}
