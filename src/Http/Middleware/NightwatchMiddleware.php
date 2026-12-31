<?php

declare(strict_types=1);

namespace Saloon\Laravel\Http\Middleware;

use Saloon\Http\PendingRequest;
use Saloon\Http\Senders\GuzzleSender;
use Saloon\Contracts\RequestMiddleware;

class NightwatchMiddleware implements RequestMiddleware
{
    /**
     * Apply Nightwatch middleware to Guzzle requests when using GuzzleSender
     */
    public function __invoke(PendingRequest $pendingRequest): void
    {
        $sender = $pendingRequest->getConnector()->sender();

        // Check if we're using the Guzzle Sender and if Nightwatch is installed.

        if (
            class_exists('Laravel\Nightwatch\Facades\Nightwatch') === false
            || $sender instanceof GuzzleSender === false
        ) {
            return;
        }

        // The sender may have sent a request before, so we'll remove the existing
        // middleware first to make sure that it's only registered once.

        $sender->getHandlerStack()->remove('nightwatch');
        $sender->addMiddleware(\Laravel\Nightwatch\Facades\Nightwatch::guzzleMiddleware(), 'nightwatch');
    }
}
