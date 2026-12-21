<?php

namespace common\helpers;

use common\components\passwordStore\Google;
use common\components\passwordStore\IdBroker;
use common\components\passwordStore\Multiple;
use ReCaptcha\ReCaptcha;
use yii\base\InvalidConfigException;
use ReCaptcha\RequestMethod\CurlPost as ReCaptchaCurlPost;
use yii\base\Security;
use yii\helpers\Json;
use yii\web\BadRequestHttpException;
use yii\web\Request;
use yii\web\ServerErrorHttpException;

class Utils
{
    public const DT_FORMAT = 'Y-m-d H:i:s';
    public const FRIENDLY_DT_FORMAT = 'l F j, Y g:iA T';
    public const DT_ISO8601 = 'Y-m-d\TH:i:s\Z';
    public const UID_REGEX = '[a-zA-Z0-9_\-]{32}';

    /**
     * Build the passwordStore component config. With no Google config, this is the store named by PASSWORDSTORE_CLASS,
     * configured by $idBrokerStoreConfig if that store is ID Broker. With Google config, it is a Multiple store that
     * writes to ID Broker and then to Google. Google is not supported by itself.
     *
     * @param string $passwordStoreClass from PASSWORDSTORE_CLASS
     * @param array $idBrokerStoreConfig from PASSWORDSTORE_IDBROKER_* env vars
     * @param array $googleStoreConfig from PASSWORDSTORE_GOOGLE_* env vars
     * @return array
     */
    public static function getPasswordStoreConfig(
        string $passwordStoreClass,
        array $idBrokerStoreConfig,
        array $googleStoreConfig
    ): array {
        // Env vars that are set but empty come through as null. Drop them, so that they keep a property's default
        // value and don't turn on the Google store.
        $isSet = fn($value) => $value !== null;
        $idBrokerStoreConfig = array_filter($idBrokerStoreConfig, $isSet);
        $googleStoreConfig = array_filter($googleStoreConfig, $isSet);

        $isIdBroker = ltrim($passwordStoreClass, '\\') === IdBroker::class;

        if (empty($googleStoreConfig)) {
            if (!$isIdBroker) {
                return ['class' => $passwordStoreClass];
            }
            return array_merge(['class' => IdBroker::class], $idBrokerStoreConfig);
        }

        if (!$isIdBroker) {
            throw new InvalidConfigException(
                'PASSWORDSTORE_GOOGLE_* requires PASSWORDSTORE_CLASS to be unset or ID Broker, not '
                . $passwordStoreClass,
                1797838655
            );
        }

        foreach (['applicationName', 'delegatedAdminEmail'] as $required) {
            if (empty($googleStoreConfig[$required])) {
                throw new InvalidConfigException(
                    "PASSWORDSTORE_GOOGLE_$required is required when other PASSWORDSTORE_GOOGLE_* vars are set",
                    1797838656
                );
            }
        }

        return [
            'class' => Multiple::class,
            'passwordStoresConfig' => [
                array_merge(['class' => IdBroker::class], $idBrokerStoreConfig),
                array_merge(['class' => Google::class], $googleStoreConfig),
            ],
        ];
    }

    /**
     * Remove secrets from a URL, or from text containing URLs, so it can be logged. A reset's uuid and a new user's
     * invite code are the secrets in emailed links. The uuid stays usable if the request to validate it fails, and an
     * invite code stays usable until the user has a password. Either can also be in a percent-encoded URL, such as a
     * ReturnTo parameter.
     */
    public static function redactUrl(string $text): string
    {
        return preg_replace(
            [
                '#((?:/|%2F)reset(?:/|%2F))[^/?&\#\s]+#i',
                '/((?:^|[?&]|%3F|%26)invite(?:=|%3D))[^&#\s]+/i',
            ],
            '$1[redacted]',
            $text
        );
    }

    /**
     * @param integer|string|null $time time as unix timestamp or mysql datetime. If omitted,
     *        the current time is used.
     * @return int
     * @throws \Exception
     */
    protected static function convertToTimestamp($time)
    {
        $time ??= time();
        $time = is_int($time) ? $time : strtotime($time);
        if ($time === false) {
            throw new \Exception('Unable to parse date to timestamp', 1468865840);
        }
        return $time;
    }

    /**
     * @param integer|string|null $time time as unix timestamp or mysql datetime. If omitted,
     *        the current time is used.
     * @return string
     * @throws \Exception
     */
    public static function getDatetime($time = null)
    {
        return date(self::DT_FORMAT, self::convertToTimestamp($time));
    }

    /**
     * @param integer|string|null $time time as unix timestamp or mysql datetime. If omitted,
     *        the current time is used.
     * @return string
     * @throws \Exception
     */
    public static function getIso8601($time = null)
    {
        return date(self::DT_ISO8601, self::convertToTimestamp($time));
    }

    /**
     * @param int $length
     * @return string
     */
    public static function generateRandomString($length = 32)
    {
        $security = new Security();
        return $security->generateRandomString($length);
    }

    /**
     * @return array
     * @throws ServerErrorHttpException
     */
    public static function getFrontendConfig()
    {
        $params = \Yii::$app->params;

        $config = [];

        $config['idpName'] = $params['idpDisplayName'];

        $config['support'] = [];
        foreach ($params['support'] as $supportOption => $value) {
            if (! empty($value)) {
                $config['support'][$supportOption] = $value;
            }
        }

        $config['passwordRules'] = $params['passwordRules'];

        return $config;
    }

    /**
     * Call reCaptcha API to verify response token
     * @param string $verificationToken
     * @param string $ipAddress
     * @return bool
     * @throws \Exception
     * @codeCoverageIgnore
     */
    public static function isRecaptchaResponseValid($verificationToken, $ipAddress)
    {
        $recaptcha = new ReCaptcha(\Yii::$app->params['recaptcha']['secretKey'], new ReCaptchaCurlPost());

        try {
            $response = $recaptcha->verify($verificationToken, $ipAddress);
        } catch (\Exception $e) {
            throw new \Exception('Error attempting to verify recaptcha token: ' . $e->getMessage(), 1666090198);
        }

        if ($response->isSuccess()) {
            return true;
        }

        \Yii::error([
            'action' => __METHOD__,
            'status' => 'error',
            'error' => Json::encode($response->getErrorCodes()),
        ]);
        throw new BadRequestHttpException(\Yii::t('app', 'Utils.RecaptchaVerifyFailure'), 1462904023);
    }

    /**
     * Get Client IP address by looking through headers for proxied requests
     * @param Request $request
     * @return string
     * @codeCoverageIgnore
     */
    public static function getClientIp(Request $request)
    {
        $checkHeaders = [
            'X-Forwarded-For',
            'X-Forwarded',
            'X-Cluster-Client-Ip',
            'Client-Ip',
        ];

        $ipAddress = $request->userIP;

        $requestHeaders = $request->getHeaders();
        foreach ($checkHeaders as $header) {
            if ($requestHeaders->has($header)) {
                $ip = trim(current(explode(',', $requestHeaders->get($header))));
                if (self::isValidIpAddress($ip)) {
                    $ipAddress = $ip;
                    break;
                }
            }
        }

        return $ipAddress;
    }

    /**
     * Check that a given string is a valid IP address
     *
     * @param  string  $ip
     * @return boolean
     */
    public static function isValidIpAddress($ip)
    {
        $flags = FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6;
        return (filter_var($ip, FILTER_VALIDATE_IP, $flags) !== false);
    }

    /**
     * Call Zxcvbn API and return full score object array
     * @param string $password
     * @return array
     * @throws \Exception
     * @codeCoverageIgnore
     */
    public static function getZxcvbnScore($password)
    {
        try {
            $zxcvbn = new \Zxcvbn\Score([
                'description_override' => [
                    'baseUrl' => \Yii::$app->params['zxcvbnApiBaseUrl'],
                ],
            ]);
            return $zxcvbn->getFull(['password' => $password])->toArray();
        } catch (\Exception $e) {
            throw $e;
        }
    }

    /**
     * Return HMAC SHA256 of access token
     * @param string $accessToken
     * @return string
     */
    public static function getAccessTokenHash($accessToken)
    {
        return hash_hmac('sha256', $accessToken, \Yii::$app->params['accessTokenHashKey']);
    }
}
