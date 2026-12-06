<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tes tidak bergantung pada hasil build aset (public/build), jadi @vite diabaikan.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}
