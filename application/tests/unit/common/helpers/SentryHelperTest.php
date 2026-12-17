<?php

namespace tests\unit\common\helpers;

use common\helpers\SentryHelper;
use Sentry\Event;
use Sil\Codeception\TestCase\Test;

class SentryHelperTest extends Test
{
    public function testRedactRequest()
    {
        $event = Event::createEvent();
        $event->setRequest([
            'url' => 'https://api.example.org/auth/login?invite=secret&ReturnTo=%2F',
            'method' => 'GET',
            'query_string' => 'invite=secret&ReturnTo=%2F',
            'headers' => [
                'Referer' => ['https://api.example.org/profile/intro?invite=secret'],
                'Accept' => ['*/*'],
            ],
        ]);

        SentryHelper::redactRequest($event);

        $this->assertSame([
            'url' => 'https://api.example.org/auth/login?invite=[redacted]&ReturnTo=%2F',
            'method' => 'GET',
            'query_string' => 'invite=[redacted]&ReturnTo=%2F',
            'headers' => [
                'Referer' => ['https://api.example.org/profile/intro?invite=[redacted]'],
                'Accept' => ['*/*'],
            ],
        ], $event->getRequest());
    }

    public function testRedactRequestWithoutRequest()
    {
        $event = Event::createEvent();

        SentryHelper::redactRequest($event);

        $this->assertSame([], $event->getRequest());
    }
}
