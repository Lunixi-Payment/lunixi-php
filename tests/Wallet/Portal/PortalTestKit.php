<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Wallet\Portal;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Auth\Ed25519Signer;
use Lunixi\Sdk\Auth\InMemoryTokenStore;
use Lunixi\Sdk\Auth\TokenManager;
use Lunixi\Sdk\Configuration;
use Lunixi\Sdk\Tests\Support\FakeHttpClient;
use Lunixi\Sdk\Tests\Support\SignatureGuardStandIn;
use Lunixi\Sdk\Wallet\Portal\CustomerSessionTokens;
use Lunixi\Sdk\Wallet\WalletClient;

/** Shared set-up of the portal tests: a signed API client on a fake transport. */
final class PortalTestKit
{
    public const BASE_URL = 'https://gw.example.com';
    public const NOW = 1_800_000_000;

    public ApiClient $api;
    public WalletClient $wallet;
    public FakeHttpClient $http;
    public string $publicKey;

    public function __construct()
    {
        $keys = Ed25519Signer::generateKeyPair();
        $this->publicKey = SignatureGuardStandIn::rawPublicKey($keys['publicKey']);
        $config = new Configuration([
            'baseUrl' => self::BASE_URL,
            'keyId' => 'mk_test_sk_kid_1',
            'privateKey' => $keys['privateKey'],
            'maxRetries' => 0,
        ]);
        $signer = new Ed25519Signer($keys['privateKey']);
        $this->http = new FakeHttpClient();
        $merchantTokens = new InMemoryTokenStore();
        $merchantTokens->set($config->tokenCacheKey(), 'at_merchant_seeded', 3600);
        $this->api = new ApiClient($config, $signer, new TokenManager($config, $signer, $this->http, $merchantTokens), $this->http);
        $this->wallet = new WalletClient($this->api);
    }

    public static function tokens(string $suffix, int $accessExpiresAt, int $refreshExpiresAt = self::NOW + 86400): CustomerSessionTokens
    {
        return new CustomerSessionTokens('at_cust_' . $suffix, 'at_custr_' . $suffix, 'sess-' . $suffix, $accessExpiresAt, $refreshExpiresAt);
    }

    /** @return array<string,mixed> */
    public static function rotated(string $suffix): array
    {
        return ['status' => 'success', 'code' => 'SUCCESS', 'data' => [
            'tokenType' => 'Bearer', 'accessToken' => 'at_cust_' . $suffix, 'refreshToken' => 'at_custr_' . $suffix,
            'sessionId' => 'sess-1', 'expiresIn' => 900, 'refreshExpiresAt' => self::NOW + 86400,
        ]];
    }

    /** @return array<string,mixed> */
    public static function error(string $code): array
    {
        return ['status' => 'error', 'code' => $code, 'message' => 'raw backend text'];
    }

    /** @return array<string,mixed> */
    public static function ok(array $data): array
    {
        return ['status' => 'success', 'code' => 'SUCCESS', 'data' => $data];
    }
}
