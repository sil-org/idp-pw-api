<?php

namespace common\helpers;

use Sentry\Event;

class SentryHelper
{
    /**
     * Remove secrets from the request URL, query string, and Referer header of a Sentry event.
     */
    public static function redactRequest(Event $event): void
    {
        $request = $event->getRequest();

        foreach (['url', 'query_string'] as $key) {
            if (isset($request[$key])) {
                $request[$key] = Utils::redactUrl($request[$key]);
            }
        }

        foreach ($request['headers'] ?? [] as $name => $values) {
            if (strtolower((string) $name) === 'referer') {
                $request['headers'][$name] = array_map([Utils::class, 'redactUrl'], (array) $values);
            }
        }

        $event->setRequest($request);
    }
}
