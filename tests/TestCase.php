<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    // RefreshDatabase runs migrate:fresh, which empties the reference tables other tests rely on; reseed straight after
    protected bool $seed = true;
}
