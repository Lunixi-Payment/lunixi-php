<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Answer reading of the agent routes.
 *
 * They can answer HTTP 200 with `success: false` (a mandate that is not
 * found: `code` `identity.agent_mandate.not_found`, `meta.statusCode` 404).
 * That is raised as an {@see ApiException} carrying that status and code
 * instead of returning an empty value. Same rule as the Node SDK
 * `rejectFailure`.
 *
 * @internal
 */
final class IdentityAgentResponse
{
    private function __construct()
    {
    }

    /**
     * @param array<string,mixed> $response
     * @throws ApiException
     */
    public static function rejectFailure(array $response): void
    {
        if (!array_key_exists('success', $response) || $response['success'] !== false) {
            return;
        }
        $meta = isset($response['meta']) && is_array($response['meta']) ? $response['meta'] : [];
        $statusCode = isset($meta['statusCode']) && is_int($meta['statusCode']) ? $meta['statusCode'] : 0;
        $message = isset($response['message']) && is_string($response['message']) && $response['message'] !== ''
            ? $response['message']
            : 'Identity request failed.';
        $code = isset($response['code']) && is_string($response['code']) ? $response['code'] : null;
        $requestId = isset($response['requestId']) && is_string($response['requestId']) ? $response['requestId'] : null;

        throw new ApiException($message, $statusCode, $code, $response, $requestId);
    }

    /**
     * The envelope's `data` after {@see rejectFailure()}.
     *
     * @param array<string,mixed> $response
     * @return array<string,mixed>
     * @throws ApiException
     */
    public static function dataOrThrow(array $response): array
    {
        self::rejectFailure($response);

        return Envelope::data($response);
    }
}
