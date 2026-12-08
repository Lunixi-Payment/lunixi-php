<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * `ContentDigest::of($body)`: the digest of a request body in
 * `Content-Digest` syntax (RFC 9530), one member: `sha-256=:<base64 of
 * SHA-256 over the body bytes>:`. Send it as
 * `agentProof.httpSignature.bodyDigest` to `agents->verify()`, next to the
 * request's own `Content-Digest` header (`contentDigest`): when the agent's
 * signature covers the body, the server compares the two and answers
 * `bodyBound`. Same rule as the Node SDK `contentDigest(body)`.
 *
 * Hash the body exactly as you received it (`file_get_contents('php://input')`),
 * before any parsing. A PHP string is a byte string: it is hashed as it is, so
 * a text body is hashed as its UTF-8 bytes. Anything that is not a string throws
 * {@see ConfigurationException}. `$algorithm` is `sha-256` (default) or
 * `sha-512`.
 */
final class ContentDigest
{
    private const HASHES = ['sha-256' => 'sha256', 'sha-512' => 'sha512'];

    private function __construct()
    {
    }

    /**
     * @param mixed $body The raw request body (a string of bytes).
     * @throws ConfigurationException
     */
    public static function of($body, string $algorithm = 'sha-256'): string
    {
        if (!in_array($algorithm, IdentityAgentValues::IDENTITY_AGENT_CONTENT_DIGEST_ALGORITHMS, true)) {
            throw new ConfigurationException(
                'contentDigest algorithm must be one of ' . implode(', ', IdentityAgentValues::IDENTITY_AGENT_CONTENT_DIGEST_ALGORITHMS) . '.'
            );
        }
        if (!is_string($body)) {
            throw new ConfigurationException('contentDigest takes the request body as a string of bytes.');
        }

        return $algorithm . '=:' . base64_encode(hash(self::HASHES[$algorithm], $body, true)) . ':';
    }
}
