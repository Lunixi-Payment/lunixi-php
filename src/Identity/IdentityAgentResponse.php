<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Identity;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Http\Envelope;

/**
 * Answer reading of the agent routes.
 *
 * A mandate, reservation, confirmation key or verification record that is
 * not found answers HTTP 404 (`code` `identity.agent_mandate.not_found`,
 * `identity.agent_mandate.reservation_not_found`,
 * `identity.agent_confirmation_key.not_found`, `identity.agent_verification.not_found`),
 * which the transport raises as an {@see ApiException}. An envelope with
 * `success: false` that still arrives with HTTP 200 is raised the same way
 * (status from `meta.statusCode`) instead of returning an empty value. Same
 * rule as the Node SDK `rejectFailure`.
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
