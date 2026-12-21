<?php

namespace tests\unit\common\components;

use common\components\passwordStore\Google;
use Google_Client;
use Google_Service_Directory;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Checks how the Google password store reads its auth config. None of this calls Google: building the client only
 * stores the config.
 */
class GooglePwTest extends TestCase
{
    private const DELEGATED_ADMIN = 'admin@example.org';

    private string $tempFile = '';

    protected function tearDown(): void
    {
        if ($this->tempFile !== '' && file_exists($this->tempFile)) {
            unlink($this->tempFile);
        }
        parent::tearDown();
    }

    private static function getAuthJson(string $clientEmail): string
    {
        return json_encode([
            'type' => 'service_account',
            'client_id' => '1234567890',
            'client_email' => $clientEmail,
            'private_key' => "-----BEGIN PRIVATE KEY-----\nnot-a-real-key\n-----END PRIVATE KEY-----\n",
        ]);
    }

    private static function getGoogleClient(array $authConfig): Google_Client
    {
        $google = new Google(array_merge([
            'applicationName' => 'Test IdP',
            'delegatedAdminEmail' => self::DELEGATED_ADMIN,
        ], $authConfig));

        return (new \ReflectionMethod(Google::class, 'getClient'))->invoke($google);
    }

    private function assertClientUses(string $clientEmail, Google_Client $client): void
    {
        $this->assertSame($clientEmail, $client->getConfig('client_email'));
        $this->assertSame(self::DELEGATED_ADMIN, $client->getConfig('subject'));
        $this->assertSame('Test IdP', $client->getConfig('application_name'));
        $this->assertSame([Google_Service_Directory::ADMIN_DIRECTORY_USER], $client->getScopes());
    }

    public function testJsonAuthString()
    {
        $client = self::getGoogleClient([
            'jsonAuthString' => self::getAuthJson('string@example.org'),
        ]);
        $this->assertClientUses('string@example.org', $client);
    }

    public function testJsonAuthConfigBase64()
    {
        $client = self::getGoogleClient([
            'jsonAuthConfigBase64' => base64_encode(self::getAuthJson('base64@example.org')),
        ]);
        $this->assertClientUses('base64@example.org', $client);
    }

    public function testJsonAuthFilePath()
    {
        $this->tempFile = tempnam(sys_get_temp_dir(), 'google-auth-');
        file_put_contents($this->tempFile, self::getAuthJson('file@example.org'));

        $client = self::getGoogleClient(['jsonAuthFilePath' => $this->tempFile]);
        $this->assertClientUses('file@example.org', $client);
    }

    public function testJsonAuthStringTakesPrecedence()
    {
        $this->tempFile = tempnam(sys_get_temp_dir(), 'google-auth-');
        file_put_contents($this->tempFile, self::getAuthJson('file@example.org'));

        $client = self::getGoogleClient([
            'jsonAuthString' => self::getAuthJson('string@example.org'),
            'jsonAuthConfigBase64' => base64_encode(self::getAuthJson('base64@example.org')),
            'jsonAuthFilePath' => $this->tempFile,
        ]);
        $this->assertClientUses('string@example.org', $client);
    }

    public function testMissingAuthConfig()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(1498056435);
        self::getGoogleClient([]);
    }

    public function testMissingAuthFile()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(1497897359);
        self::getGoogleClient(['jsonAuthFilePath' => '/nonexistent/google-auth.json']);
    }
}
