<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;
    use RefreshDatabase;

    /**
     * Seed the 4 demo users before each test.
     */
    protected $seed = true;

    /**
     * Fixed USD/EUR rates, so tests never call the real currency API.
     */
    protected const RATES = ['USDEUR' => 0.9, 'EURUSD' => 1.1];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        Http::preventStrayRequests();

        Http::fake([
            'api.apilayer.com/*' => function ($request) {
                $rate = self::RATES[$request['from'].$request['to']];

                return Http::response([
                    'success' => true,
                    'info' => ['quote' => $rate],
                    'result' => $request['amount'] * $rate,
                ]);
            },
        ]);
    }
}
