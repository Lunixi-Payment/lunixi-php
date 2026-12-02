<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Http\HttpClientInterface;

/**
 * The parts of {@see SanctionClient::uploadBatchFile()} that run outside the
 * gateway: reading the file, its sha256, and the PUT of each part to the
 * signed storage URL the upload session returned.
 *
 * @internal
 */
final class SanctionBatchUpload
{
    /** Content type per accepted file extension (the sanction service reads the extension). */
    public const CONTENT_TYPES = [
        'csv' => 'text/csv',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    private function __construct()
    {
    }

    /**
     * The upload-session body of a file: `fileName`, `contentType`, `bytes`, `sha256`.
     *
     * @return array{fileName:string, contentType:string, bytes:int, sha256:string}
     * @throws ConfigurationException when the file cannot be read or its name has no .csv/.xlsx extension.
     */
    public static function declaration(string $path, ?string $fileName, ?string $contentType): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new ConfigurationException(sprintf('The batch file %s cannot be read.', json_encode($path)));
        }
        $bytes = filesize($path);
        if ($bytes === false || $bytes < 1) {
            throw new ConfigurationException(sprintf('The batch file %s is empty.', json_encode($path)));
        }
        $name = trim($fileName ?? basename($path));
        $extension = self::extensionOf($name);
        if ($extension === null) {
            throw new ConfigurationException(sprintf('fileName must end in .csv or .xlsx; got %s.', json_encode($name)));
        }
        $sha256 = hash_file('sha256', $path);
        if ($sha256 === false) {
            throw new ConfigurationException(sprintf('The batch file %s cannot be read.', json_encode($path)));
        }

        return [
            'fileName' => $name,
            'contentType' => $contentType !== null && $contentType !== '' ? $contentType : self::CONTENT_TYPES[$extension],
            'bytes' => $bytes,
            'sha256' => $sha256,
        ];
    }

    /**
     * An upload session is used only if its parts can be sent as the contract
     * describes: an upload id, and parts 1..n with an http(s) URL whose sizes
     * add up to the file. Anything else fails before a byte is sent.
     *
     * @param array<string,mixed> $session
     * @return array<int,array{partNo:int, url:string, bytes:int}>
     * @throws ApiException
     */
    public static function parts(array $session, int $bytes): array
    {
        $parts = $session['parts'] ?? null;
        $usable = is_string($session['uploadId'] ?? null) && $session['uploadId'] !== ''
            && is_array($parts) && $parts !== [];
        $checked = [];
        $total = 0;
        if ($usable) {
            foreach (array_values($parts) as $index => $part) {
                $partNo = is_array($part) ? ($part['partNo'] ?? null) : null;
                $url = is_array($part) ? ($part['url'] ?? null) : null;
                $size = is_array($part) ? ($part['bytes'] ?? null) : null;
                if ($partNo !== $index + 1 || !is_string($url) || !self::isUploadUrl($url) || !is_int($size) || $size < 1) {
                    $usable = false;
                    break;
                }
                $checked[] = ['partNo' => $partNo, 'url' => $url, 'bytes' => $size];
                $total += $size;
            }
        }
        if (!$usable || $total !== $bytes) {
            throw new ApiException('The batch upload session did not return usable upload parts.', 0, null, $session);
        }

        return $checked;
    }

    /**
     * Reads `$length` bytes of the file from `$offset`.
     *
     * @param resource $handle
     * @throws ConfigurationException
     */
    public static function read($handle, int $offset, int $length): string
    {
        if (fseek($handle, $offset) !== 0) {
            throw new ConfigurationException('The batch file could not be read while it was being uploaded.');
        }
        $body = '';
        while (strlen($body) < $length) {
            $chunk = fread($handle, $length - strlen($body));
            if ($chunk === false || $chunk === '') {
                throw new ConfigurationException('The batch file became shorter while it was being uploaded.');
            }
            $body .= $chunk;
        }

        return $body;
    }

    /**
     * The PUT of one part to its signed storage URL. It deliberately does NOT
     * go through ApiClient: that adds the bearer access token, which must
     * never reach the storage host (a signed URL also rejects a request that
     * carries an Authorization header). Only the body and its Content-Length
     * are sent. Returns the part's ETag, verbatim.
     *
     * @param array{partNo:int, url:string, bytes:int} $part
     * @throws ApiException
     */
    public static function put(HttpClientInterface $storage, float $timeout, array $part, string $body): string
    {
        try {
            $response = $storage->send('PUT', $part['url'], ['Content-Length' => (string) strlen($body)], $body, $timeout);
        } catch (ApiException $transportError) {
            throw new ApiException(
                sprintf('Batch file upload to storage failed (part %d): %s', $part['partNo'], $transportError->getMessage()),
                0,
                null,
                null,
                null,
                $transportError
            );
        }
        if (!$response->isSuccess()) {
            $code = preg_match('/<Code>([A-Za-z0-9.]{1,64})<\/Code>/', $response->body(), $match) === 1 ? $match[1] : null;
            throw new ApiException(
                sprintf('Batch file upload to storage failed (part %d, HTTP %d%s).', $part['partNo'], $response->statusCode(), $code !== null ? ', ' . $code : ''),
                $response->statusCode(),
                $code
            );
        }
        $etag = $response->header('etag');
        if ($etag === null || $etag === '') {
            throw new ApiException(sprintf('Storage accepted part %d without an ETag.', $part['partNo']), $response->statusCode());
        }

        return $etag;
    }

    private static function extensionOf(string $fileName): ?string
    {
        if (preg_match('/\.([A-Za-z0-9]{1,8})$/', $fileName, $match) !== 1) {
            return null;
        }
        $extension = strtolower($match[1]);

        return isset(self::CONTENT_TYPES[$extension]) ? $extension : null;
    }

    private static function isUploadUrl(string $url): bool
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return in_array(is_string($scheme) ? strtolower($scheme) : '', ['https', 'http'], true);
    }
}
