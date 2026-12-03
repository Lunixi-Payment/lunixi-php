<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Wallet\Portal;

use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\Envelope;

/**
 * A merchant-vouched customer session as it is kept between requests: the
 * bound access token (`at_cust_…`), the single-use refresh token
 * (`at_custr_…`), the session id and both expiries as epoch seconds.
 *
 * Both tokens are bearer secrets of one customer; a {@see CustomerTokenStoreInterface}
 * keeps them encrypted at rest. They are useless without the merchant key's
 * signature, but a leaked refresh token used first by someone else ends the
 * session for the customer.
 */
final class CustomerSessionTokens
{
    /** Seconds before the access token's expiry at which it is refreshed. */
    public const ACCESS_SKEW_SECONDS = 30;

    private string $accessToken;
    private string $refreshToken;
    private string $sessionId;
    private int $accessExpiresAt;
    private int $refreshExpiresAt;

    public function __construct(string $accessToken, string $refreshToken, string $sessionId, int $accessExpiresAt, int $refreshExpiresAt)
    {
        if (strncmp($accessToken, 'at_cust_', 8) !== 0 || strncmp($refreshToken, 'at_custr_', 9) !== 0) {
            throw new ConfigurationException('Not a customer session token pair (at_cust_… / at_custr_…).');
        }
        if (preg_match('/\s/', $accessToken . $refreshToken) === 1) {
            throw new ConfigurationException('Customer session tokens cannot contain whitespace.');
        }
        $this->accessToken = $accessToken;
        $this->refreshToken = $refreshToken;
        $this->sessionId = $sessionId;
        $this->accessExpiresAt = $accessExpiresAt;
        $this->refreshExpiresAt = $refreshExpiresAt;
    }

    /**
     * From the answer of `customerSessions->complete()` or `->refresh()`
     * (`accessToken`, `refreshToken`, `sessionId`, `expiresIn` seconds,
     * `refreshExpiresAt` epoch seconds).
     *
     * @param array<string,mixed> $answer
     * @throws ConfigurationException when the answer does not carry a session.
     */
    public static function fromIssued(array $answer, ?int $now = null): self
    {
        $data = Envelope::data($answer);
        $now = $now ?? time();
        $access = $data['accessToken'] ?? null;
        $refresh = $data['refreshToken'] ?? null;
        $expiresIn = $data['expiresIn'] ?? null;
        $refreshExpiresAt = $data['refreshExpiresAt'] ?? null;
        if (!is_string($access) || !is_string($refresh) || !is_numeric($expiresIn) || !is_numeric($refreshExpiresAt)) {
            throw new ConfigurationException('The answer does not carry a customer session.');
        }
        $sessionId = is_string($data['sessionId'] ?? null) ? $data['sessionId'] : '';

        return new self($access, $refresh, $sessionId, $now + max(0, (int) $expiresIn), (int) $refreshExpiresAt);
    }

    /**
     * Restores a pair written by {@see toArray()}; null for anything else, so a
     * damaged record reads as "no session" instead of failing the page.
     *
     * @param mixed $stored
     */
    public static function fromArray($stored): ?self
    {
        if (!is_array($stored)) {
            return null;
        }
        $access = $stored['accessToken'] ?? null;
        $refresh = $stored['refreshToken'] ?? null;
        $sessionId = $stored['sessionId'] ?? '';
        $accessExpiresAt = $stored['accessExpiresAt'] ?? null;
        $refreshExpiresAt = $stored['refreshExpiresAt'] ?? null;
        if (!is_string($access) || !is_string($refresh) || !is_string($sessionId) || !is_int($accessExpiresAt) || !is_int($refreshExpiresAt)) {
            return null;
        }
        try {
            return new self($access, $refresh, $sessionId, $accessExpiresAt, $refreshExpiresAt);
        } catch (ConfigurationException $damaged) {
            return null;
        }
    }

    /** @return array{accessToken:string,refreshToken:string,sessionId:string,accessExpiresAt:int,refreshExpiresAt:int} */
    public function toArray(): array
    {
        return [
            'accessToken' => $this->accessToken,
            'refreshToken' => $this->refreshToken,
            'sessionId' => $this->sessionId,
            'accessExpiresAt' => $this->accessExpiresAt,
            'refreshExpiresAt' => $this->refreshExpiresAt,
        ];
    }

    public function accessToken(): string
    {
        return $this->accessToken;
    }

    public function refreshToken(): string
    {
        return $this->refreshToken;
    }

    public function sessionId(): string
    {
        return $this->sessionId;
    }

    public function accessExpiresAt(): int
    {
        return $this->accessExpiresAt;
    }

    public function refreshExpiresAt(): int
    {
        return $this->refreshExpiresAt;
    }

    /** The access token is expired, or will be within {@see ACCESS_SKEW_SECONDS}. */
    public function accessExpired(int $now): bool
    {
        return $now >= $this->accessExpiresAt - self::ACCESS_SKEW_SECONDS;
    }

    /** The session can no longer be refreshed. */
    public function refreshExpired(int $now): bool
    {
        return $now >= $this->refreshExpiresAt;
    }

    /** Same token pair (the other side has not rotated it). */
    public function sameRefreshToken(self $other): bool
    {
        return hash_equals($this->refreshToken, $other->refreshToken);
    }
}
