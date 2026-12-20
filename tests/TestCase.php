<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // Laravel 11+ discovers bootstrap/app.php automatically; no
    // CreatesApplication trait is needed in the Laravel 13 skeleton.
}
