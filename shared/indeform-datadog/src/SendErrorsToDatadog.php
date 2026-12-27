<?php

namespace Mowd\IndeformDatadog;

use Illuminate\Log\Logger;

/** Branche l'envoi à Datadog sur un canal de journal (option « tap » de Laravel). */
class SendErrorsToDatadog
{
    public function __invoke(Logger $logger): void
    {
        if (! Datadog::logsEnabled()) {
            return;
        }

        $handler = new DatadogHandler(config('datadog.log_level'));
        $logger->getLogger()->pushHandler($handler);
        app()->terminating(fn () => $handler->flush());
    }
}
