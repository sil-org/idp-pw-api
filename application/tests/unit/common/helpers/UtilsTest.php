<?php

namespace tests\unit\common\helpers;

use common\components\passwordStore\Google;
use common\components\passwordStore\IdBroker;
use common\components\passwordStore\Multiple;
use common\helpers\Utils;
use Sil\Codeception\TestCase\Test;
use yii\base\InvalidConfigException;

class UtilsTest extends Test
{
    public function testUidRegexGenerateRandomString()
    {
        $regex = '/' . Utils::UID_REGEX . '/';
        for ($i = 0; $i < 50; $i++) {
            $uid = Utils::generateRandomString();
            $this->assertRegExp($regex, $uid);
        }
    }

    public function testRedactUrl()
    {
        $uuid = '0b1c2d3e-4f50-4617-8293-a4b5c6d7e8f9';
        $cases = [
            "/reset/$uuid/validate" => '/reset/[redacted]/validate',
            "/reset/$uuid?a=b" => '/reset/[redacted]?a=b',
            "cURL error 7: Failed to connect (see https://curl.se) for http://broker/reset/$uuid/verify"
                => 'cURL error 7: Failed to connect (see https://curl.se) for http://broker/reset/[redacted]/verify',
            "/auth/login?invite=$uuid" => '/auth/login?invite=[redacted]',
            "/auth/login?ReturnTo=%2Fa&invite=$uuid&ReturnToOnError=%2Fb"
                => '/auth/login?ReturnTo=%2Fa&invite=[redacted]&ReturnToOnError=%2Fb',
            "invite=$uuid&ReturnTo=%2Fa" => 'invite=[redacted]&ReturnTo=%2Fa',
            "/auth/login?ReturnTo=https%3A%2F%2Fui%2F%23%2Fpassword%2Freset%2F$uuid%2Fverify%2F0&a=b"
                => '/auth/login?ReturnTo=https%3A%2F%2Fui%2F%23%2Fpassword%2Freset%2F[redacted]&a=b',
            "/auth/login?ReturnTo=https%3A%2F%2Fui%2F%23%2Fprofile%2Fintro%3Finvite%3D$uuid&a=b"
                => '/auth/login?ReturnTo=https%3A%2F%2Fui%2F%23%2Fprofile%2Fintro%3Finvite%3D[redacted]&a=b',
            "/auth/login?ReturnTo=%2fintro%3fa%3db%26invite%3d$uuid"
                => '/auth/login?ReturnTo=%2fintro%3fa%3db%26invite%3d[redacted]',
            '/reset' => '/reset',
            '/auth/login?ReturnTo=%2Fprofile' => '/auth/login?ReturnTo=%2Fprofile',
        ];

        foreach ($cases as $url => $expected) {
            $this->assertSame($expected, Utils::redactUrl($url));
        }
    }

    public function testIsValidIpAddress()
    {
        $this->assertTrue(Utils::isValidIpAddress('127.0.0.1'));
        $this->assertTrue(Utils::isValidIpAddress('fe80::58bb:d8ff:feec:ff6c'));
        $this->assertFalse(Utils::isValidIpAddress('not an ip address'));
        $this->assertFalse(Utils::isValidIpAddress('10.256.123.123'));
    }

    public function testGetFrontendConfig()
    {
        \Yii::$app->params = [
            'idpDisplayName' => 'My IdP',
            'passwordRules' => [
                'minLength' => 10,
                'maxLength' => 72,
                'minScore' => 2,
                'enableHIBP' => true,
            ],
            'recaptcha' => [
                'siteKey' => 'key',
                'secretKey' => 'secret',
            ],
            'support' => [
                'phone' => '123-123-1234',
                'email' => 'email@domain.com',
                'url' => 'http://url',
            ],
        ];

        $params = \Yii::$app->params;
        $config = Utils::getFrontendConfig();
        $this->assertEquals($params['idpDisplayName'], $config['idpName']);

        $expectedPasswordRules = [
            'minLength' => 10,
            'maxLength' => 72,
            'minScore' => 2,
            'enableHIBP' => true,
        ];

        $this->assertEquals($expectedPasswordRules, $config['passwordRules']);

        $expectedSupport = [
            'phone' => '123-123-1234',
            'email' => 'email@domain.com',
            'url' => 'http://url',
        ];

        $this->assertEquals($expectedSupport, $config['support']);
    }

    public function testGetIso8601()
    {
        $expected = '2016-06-15T13:09:28Z';
        $timestamp = 1465996168;

        $this->assertEquals($expected, Utils::getIso8601($timestamp));
    }

    public function testGetDatetime()
    {
        $expected = '2016-07-18 18:17:18';
        $timestamp = 1468865838;

        $this->assertEquals($expected, Utils::getDatetime($timestamp));
    }

    private const GOOGLE_CONFIG = [
        'applicationName' => 'Test IdP',
        'delegatedAdminEmail' => 'admin@example.org',
        'jsonAuthString' => '{}',
        'searchDomain' => 'example.org',
    ];

    public function testGetPasswordStoreConfigIdBrokerOnly()
    {
        $this->assertEquals(
            ['class' => IdBroker::class],
            Utils::getPasswordStoreConfig(IdBroker::class, [], [])
        );
        $this->assertEquals(
            ['class' => IdBroker::class, 'displayName' => 'Identity'],
            Utils::getPasswordStoreConfig('\\' . IdBroker::class, ['displayName' => 'Identity'], [])
        );
    }

    public function testGetPasswordStoreConfigOtherClass()
    {
        $this->assertEquals(
            ['class' => 'tests\\mock\\passwordstore\\Component'],
            Utils::getPasswordStoreConfig('tests\\mock\\passwordstore\\Component', ['displayName' => 'Identity'], [])
        );
    }

    public function testGetPasswordStoreConfigWithGoogle()
    {
        $this->assertEquals(
            [
                'class' => Multiple::class,
                'passwordStoresConfig' => [
                    ['class' => IdBroker::class, 'displayName' => 'Identity'],
                    array_merge(['class' => Google::class], self::GOOGLE_CONFIG),
                ],
            ],
            Utils::getPasswordStoreConfig(IdBroker::class, ['displayName' => 'Identity'], self::GOOGLE_CONFIG)
        );
    }

    public function testGetPasswordStoreConfigIgnoresEmptyValues()
    {
        $this->assertEquals(
            ['class' => IdBroker::class],
            Utils::getPasswordStoreConfig(
                IdBroker::class,
                ['displayName' => null],
                ['applicationName' => null, 'searchDomain' => null]
            )
        );
    }

    public function testGetPasswordStoreConfigGoogleWithOtherClass()
    {
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionCode(1797838655);
        Utils::getPasswordStoreConfig(Google::class, [], self::GOOGLE_CONFIG);
    }

    public function testGetPasswordStoreConfigGoogleMissingRequired()
    {
        foreach (['applicationName', 'delegatedAdminEmail'] as $required) {
            $config = self::GOOGLE_CONFIG;
            unset($config[$required]);
            try {
                Utils::getPasswordStoreConfig(IdBroker::class, [], $config);
                $this->fail("No exception for missing $required");
            } catch (InvalidConfigException $e) {
                $this->assertEquals(1797838656, $e->getCode());
                $this->assertStringContainsString("PASSWORDSTORE_GOOGLE_$required", $e->getMessage());
            }
        }
    }
}
