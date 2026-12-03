<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

use Generator;
use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * Saved transfer recipients — `$lunixi->bankConnect()->transferRecipients()`.
 *
 *   list / iterate   GET    /api/v1/bank-connect/transfer-recipients
 *   create           POST   /api/v1/bank-connect/transfer-recipients  (201)
 *   update           PATCH  /api/v1/bank-connect/transfer-recipients/{recipientId}
 *   delete           DELETE /api/v1/bank-connect/transfer-recipients/{recipientId}
 *
 * Same scope (`bank-connect:transfer`) and IP allowlist rule as transfers.
 * The full IBAN is never returned (only the masked one). One recipient per
 * IBAN and environment: creating an IBAN that is already saved is 409
 * `bank_connect.transfer.recipient_exists` (`details.recipientId`).
 */
final class BankTransferRecipientClient
{
    private ApiClient $api;

    public function __construct(ApiClient $api)
    {
        $this->api = $api;
    }

    /**
     * Saved recipients, newest first.
     *
     * @param array<string,mixed> $filters q (1–64; name, nickname or bank name), limit (1–100), cursor.
     * @return BankConnectPage<BankTransferRecipient>
     * @throws ApiException
     */
    public function list(array $filters = []): BankConnectPage
    {
        return new BankConnectPage(
            BankTransferRequests::send($this->api, 'listTransferRecipients', [], BankTransferRequests::query('listTransferRecipients', $filters)),
            static fn (array $row): BankTransferRecipient => new BankTransferRecipient($row)
        );
    }

    /**
     * @param array<string,mixed> $filters See {@see list()}.
     * @return Generator<int,BankTransferRecipient>
     */
    public function iterate(array $filters = []): Generator
    {
        do {
            $page = $this->list($filters);
            foreach ($page->items() as $item) {
                yield $item;
            }
            $filters['cursor'] = $page->nextCursor();
        } while ($page->hasMore());
    }

    /**
     * Adds a recipient (HTTP 201).
     *
     * @param array<string,mixed> $request iban (TR IBAN), name (2–140), optional nickname (≤ 64).
     * @throws ApiException 409 `bank_connect.transfer.recipient_exists`, 400 `bank_connect.validation.invalid`.
     */
    public function create(array $request): BankTransferRecipient
    {
        $body = BankTransferRequests::body('createTransferRecipient', $request);
        $body['name'] = BankTransferRequests::name('name', $body['name']);
        if (isset($body['nickname'])) {
            $body['nickname'] = BankTransferRequests::nickname($body['nickname']);
        }

        return new BankTransferRecipient(BankTransferRequests::dataOf(
            BankTransferRequests::send($this->api, 'createTransferRecipient', [], [], $body)
        ));
    }

    /**
     * Changes name and/or nickname; the IBAN cannot change. `'nickname' => ''`
     * removes the nickname (sent as is).
     *
     * @param array<string,mixed> $changes name, nickname.
     * @throws ApiException 404 `bank_connect.transfer.recipient_not_found`.
     */
    public function update(string $recipientId, array $changes): BankTransferRecipient
    {
        $unknown = array_diff(array_map('strval', array_keys($changes)), ['name', 'nickname']);
        if ($unknown !== []) {
            throw new ConfigurationException('updateTransferRecipient does not accept ' . implode(', ', $unknown) . '.');
        }
        $body = [];
        if (array_key_exists('name', $changes) && $changes['name'] !== null) {
            $body['name'] = BankTransferRequests::name('name', $changes['name']);
        }
        if (array_key_exists('nickname', $changes) && $changes['nickname'] !== null) {
            $body['nickname'] = BankTransferRequests::nickname($changes['nickname']);
        }
        if ($body === []) {
            throw new ConfigurationException('updateTransferRecipient needs name or nickname.');
        }

        return new BankTransferRecipient(BankTransferRequests::dataOf(BankTransferRequests::send(
            $this->api,
            'updateTransferRecipient',
            ['recipientId' => BankTransferRequests::requireId($recipientId, 'recipientId')],
            [],
            $body
        )));
    }

    /**
     * Removes a recipient. Past transfers are not affected; the IBAN can be added again.
     *
     * @throws ApiException 404 `bank_connect.transfer.recipient_not_found`.
     */
    public function delete(string $recipientId): void
    {
        BankTransferRequests::send(
            $this->api,
            'deleteTransferRecipient',
            ['recipientId' => BankTransferRequests::requireId($recipientId, 'recipientId')]
        );
    }
}
