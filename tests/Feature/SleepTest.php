<?php

declare(strict_types=1);

use Saloon\Config;
use Illuminate\Support\Sleep;
use Saloon\Laravel\Facades\Saloon;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Tests\Fixtures\Requests\UserRequest;
use Saloon\Laravel\Tests\Fixtures\Connectors\TestConnector;

test('the interval between retries can be faked with Sleep', function () {
    Sleep::fake();

    Saloon::fake([
        MockResponse::make(status: 500),
        MockResponse::make(status: 500),
        MockResponse::make(['name' => 'Sam']),
    ]);

    $response = (new TestConnector)->sendAndRetry(new UserRequest, 3, 300, useExponentialBackoff: true);

    expect($response->json())->toEqual(['name' => 'Sam']);

    Sleep::assertSequence([
        Sleep::for(300)->milliseconds(),
        Sleep::for(600)->milliseconds(),
    ]);
});

test('the delay of a request can be faked with Sleep', function () {
    Sleep::fake();

    Saloon::fake([MockResponse::make(['name' => 'Sam'])]);

    $request = new UserRequest;
    $request->delay()->set(200);

    (new TestConnector)->send($request);

    Sleep::assertSequence([
        Sleep::for(200)->milliseconds(),
    ]);
});

test('a retry without an interval does not sleep', function () {
    Sleep::fake();

    Saloon::fake([
        MockResponse::make(status: 500),
        MockResponse::make(['name' => 'Sam']),
    ]);

    (new TestConnector)->sendAndRetry(new UserRequest, 2);

    Sleep::assertNeverSlept();
});

test('a delay really sleeps when Sleep is not faked', function () {
    Saloon::fake([MockResponse::make(['name' => 'Sam'])]);

    $request = new UserRequest;
    $request->delay()->set(50);

    $start = hrtime(true);

    (new TestConnector)->send($request);

    expect((hrtime(true) - $start) / 1_000_000)->toBeGreaterThanOrEqual(40);
});

test('faking sleep still works after a test has reset the sleep handler', function () {
    Config::sleepUsing(null);

    $this->refreshApplication();

    Sleep::fake();

    Config::sleep(300_000);

    Sleep::assertSequence([
        Sleep::for(300)->milliseconds(),
    ]);
});
