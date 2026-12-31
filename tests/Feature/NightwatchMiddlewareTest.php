<?php

declare(strict_types=1);

use Saloon\Http\PendingRequest;
use Saloon\Http\Senders\GuzzleSender;
use Saloon\Laravel\Tests\Fixtures\Requests\UserRequest;
use Saloon\Laravel\Http\Middleware\NightwatchMiddleware;
use Saloon\Laravel\Tests\Fixtures\Connectors\TestConnector;

test('nightwatch middleware is invoked without errors when nightwatch is not available', function () {
    $connector = TestConnector::make();
    $request = new UserRequest();
    $pendingRequest = new PendingRequest($connector, $request);

    $middleware = new NightwatchMiddleware();

    // Should not throw any exceptions even when Nightwatch is not available
    expect(function () use ($middleware, $pendingRequest) {
        $middleware($pendingRequest);
    })->not->toThrow(Exception::class);
});

test('nightwatch middleware checks for guzzle sender', function () {
    $connector = TestConnector::make();
    $request = new UserRequest();
    $pendingRequest = new PendingRequest($connector, $request);

    $middleware = new NightwatchMiddleware();

    // Should handle gracefully for any sender type
    expect(function () use ($middleware, $pendingRequest) {
        $middleware($pendingRequest);
    })->not->toThrow(Exception::class);
});

test('nightwatch middleware is only registered once on the handler stack for long-lived connectors', function () {
    requireNightwatchMock();

    $connector = TestConnector::make();
    $pendingRequest = new PendingRequest($connector, new UserRequest());

    $middleware = new NightwatchMiddleware();

    // Simulate multiple requests being sent
    $middleware($pendingRequest);
    $middleware($pendingRequest);

    // The application can terminate between requests, for example with Octane
    $this->app->terminate();

    $middleware($pendingRequest);

    expect(countNightwatchMiddleware($connector->sender()))->toBe(1);
});

test('nightwatch middleware is registered on a new sender that reuses the object ID of a destroyed sender', function () {
    requireNightwatchMock();

    $middleware = new NightwatchMiddleware();
    $senderIds = [];

    // PHP decides when to reuse an object ID, so we'll create senders until it does

    for ($i = 0; $i < 1000; $i++) {
        $connector = TestConnector::make();

        $middleware(new PendingRequest($connector, new UserRequest()));

        $senderId = spl_object_id($connector->sender());

        if (isset($senderIds[$senderId])) {
            expect(countNightwatchMiddleware($connector->sender()))->toBe(1);

            return;
        }

        $senderIds[$senderId] = true;

        unset($connector);
        gc_collect_cycles();
    }

    $this->markTestSkipped('PHP did not reuse an object ID.');
});

function requireNightwatchMock(): void
{
    if (! class_exists('Laravel\Nightwatch\Facades\Nightwatch')) {
        require_once __DIR__ . '/../Fixtures/Middleware/NightwatchMock.php';
    }
}

function countNightwatchMiddleware(GuzzleSender $sender): int
{
    $handlerStack = $sender->getHandlerStack();
    $stack = (new ReflectionClass($handlerStack))->getProperty('stack')->getValue($handlerStack);

    return count(array_filter(
        $stack,
        static fn (array $entry): bool => ($entry[1] ?? null) === 'nightwatch'
    ));
}
