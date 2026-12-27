<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Mail;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests never send real email. The app loads each company's saved SMTP
        // settings at runtime, which overrides MAIL_MAILER=array; a real SMTP
        // call once hung the whole smoke run. Tests that assert mail still work.
        Mail::fake();

        // Some PDF code calls set_time_limit(300) for web requests. In one long
        // PHPUnit process that limit never resets, so a later test was killed
        // five minutes on. Clear it before each test.
        set_time_limit(0);
    }
}
