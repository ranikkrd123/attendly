<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Runs before RefreshDatabase drops the tables, so a wrong setting cannot wipe real data. */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if ($database !== ':memory:' && ! preg_match('/^attendly_test(_\w+)?$/', $database)) {
            throw new \RuntimeException("Refusing to run tests against the database '{$database}'.");
        }

        return parent::setUpTraits();
    }
}
