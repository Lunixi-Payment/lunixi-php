<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * The derived challenge of a reservation confirmation
 * (`agents->createReservationConfirmationChallenge()`), checked on your side.
 * Same rules as the Node SDK `verifyConfirmationChallenge()`.
 *
 *   contextDigest = lowercase hex of SHA-256 over the UTF-8 canonical JSON of
 *                   `context` (keys sorted, no whitespace: the canonical JSON
 *                   of {@see ArgumentsDigest}; the context holds only
 *                   strings, null and the integer `v`)
 *   challenge     = base64url (no padding) of SHA-256(serverNonce bytes (32)
 *                   || contextDigest bytes (32))
 *
 * {@see verify()} recomputes both from the answer's `serverNonce` and
 * `context` and compares them with its `contextDigest` and `challenge` in
 * constant time. `true` means the challenge your user signs with the passkey
 * is bound to exactly this context. It does not say the context is the one you
 * expected: compare `context` with your own call as well (reservation id,
 * amount, currency, action, arguments digest).
 */
final class ConfirmationChallenge
{
    private const SERVER_NONCE = '/^[A-Za-z0-9_-]{43}$/D';
    private const CONTEXT_DIGEST = '/^[0-9a-f]{64}$/D';
    private const CHALLENGE = '/^[A-Za-z0-9_-]{43}$/D';
    private const NONCE_BYTES = 32;
    /** `context.typ` of a reservation confirmation challenge. */
    private const CONTEXT_TYPE = 'agent_confirmation_context';

    private function __construct()
    {
    }

    /**
     * `contextDigest` of a confirmation context (an associative array or a
     * `\stdClass`, as decoded from the answer).
     *
     * @param mixed $context
     * @throws ConfigurationException for a value that is not an object or that canonical JSON cannot encode.
     */
    public static function contextDigest($context): string
    {
        $normalised = self::object($context);
        if ($normalised === null) {
            throw new ConfigurationException('ConfirmationChallenge::contextDigest takes the context object of the challenge answer.');
        }

        return hash('sha256', ArgumentsDigest::canonicalJson($normalised));
    }

    /**
     * `challenge` derived from a server nonce (base64url of 32 bytes) and a
     * context digest (64 lowercase hex).
     *
     * @throws ConfigurationException for a malformed input (the message never contains the value).
     */
    public static function derive(string $serverNonce, string $contextDigest): string
    {
        $nonce = self::nonceBytes($serverNonce);
        if ($nonce === null) {
            throw new ConfigurationException('serverNonce must be the base64url of 32 bytes.');
        }
        if (preg_match(self::CONTEXT_DIGEST, $contextDigest) !== 1) {
            throw new ConfigurationException('contextDigest must be 64 lowercase hex characters.');
        }

        return self::challengeOf($nonce, $contextDigest);
    }

    /**
     * True when `challenge` is derived from `serverNonce` and the digest of
     * `context`, and `contextDigest` (when present) is that digest. `$answer`:
     * the answer of `createReservationConfirmationChallenge()` as returned
     * (`serverNonce`, `context`, `challenge`, `contextDigest`?). Malformed
     * members, a context whose `typ` is not `agent_confirmation_context` or
     * whose `v` is not 1, or an answer without `serverNonce` / `context` (a
     * challenge that is not derived) answer false.
     *
     * @param array<string,mixed>|\stdClass $answer
     */
    public static function verify($answer): bool
    {
        if ($answer instanceof \stdClass) {
            $answer = get_object_vars($answer);
        }
        if (!is_array($answer)) {
            throw new ConfigurationException('ConfirmationChallenge::verify takes the challenge answer (serverNonce, context, challenge, contextDigest?).');
        }
        $nonce = is_string($answer['serverNonce'] ?? null) ? self::nonceBytes($answer['serverNonce']) : null;
        $context = self::object($answer['context'] ?? null);
        if ($nonce === null || $context === null || !self::verifiable($context)) {
            return false;
        }
        $challenge = $answer['challenge'] ?? null;
        if (!is_string($challenge) || preg_match(self::CHALLENGE, $challenge) !== 1) {
            return false;
        }
        $given = $answer['contextDigest'] ?? null;
        if ($given !== null && (!is_string($given) || preg_match(self::CONTEXT_DIGEST, $given) !== 1)) {
            return false;
        }
        try {
            $digest = hash('sha256', ArgumentsDigest::canonicalJson($context));
        } catch (ConfigurationException $error) {
            return false;
        }
        $digestMatches = $given === null || hash_equals($digest, $given);
        $challengeMatches = hash_equals(self::challengeOf($nonce, $digest), $challenge);

        return $digestMatches && $challengeMatches;
    }

    /**
     * The context as an associative array, or null when it is not an object.
     *
     * @param mixed $value
     * @return array<string,mixed>|null
     */
    private static function object($value): ?array
    {
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        }
        if (!is_array($value)) {
            return null;
        }
        foreach (array_keys($value) as $key) {
            if (!is_string($key)) {
                return null;
            }
        }

        return $value;
    }

    /** @param array<string,mixed> $context */
    private static function verifiable(array $context): bool
    {
        if (($context['typ'] ?? null) !== self::CONTEXT_TYPE
            || ($context['v'] ?? null) !== IdentityAgentValues::IDENTITY_AGENT_CONFIRMATION_CONTEXT_VERSION) {
            return false;
        }
        foreach ($context as $key => $value) {
            if ($key !== 'v' && $value !== null && !is_string($value)) {
                return false;
            }
        }

        return true;
    }

    private static function nonceBytes(string $serverNonce): ?string
    {
        if (preg_match(self::SERVER_NONCE, $serverNonce) !== 1) {
            return null;
        }
        $bytes = base64_decode(strtr($serverNonce, '-_', '+/') . '=', true);
        if ($bytes === false || strlen($bytes) !== self::NONCE_BYTES || self::base64url($bytes) !== $serverNonce) {
            return null;
        }

        return $bytes;
    }

    private static function challengeOf(string $nonce, string $contextDigest): string
    {
        return self::base64url(hash('sha256', $nonce . (string) hex2bin($contextDigest), true));
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
