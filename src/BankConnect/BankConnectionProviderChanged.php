<?php

declare(strict_types=1);

namespace Lunixi\Sdk\BankConnect;

use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Webhook\WebhookEvent;

/**
 * The `data` of a verified `bank_connection.provider_changed` webhook: a
 * connection moved to another provider.
 *
 *     $event = $lunixi->webhooks()->verify($rawBody, $headers, $secret);
 *     if ($event->type() === BankConnectionEvents::PROVIDER_CHANGED) {
 *         $change = BankConnectionProviderChanged::fromEvent($event);
 *     }
 *
 * The old connection (previousConnectionId()) is DISCONNECTED with the status
 * reason `provider_migrated`; connectionId() is the new one. Replace the
 * stored account ids with accountLinks(). A field without a value is null.
 */
final class BankConnectionProviderChanged extends BankConnectResource
{
    /** @throws ConfigurationException When the event is of another type. */
    public static function fromEvent(WebhookEvent $event): self
    {
        if ($event->type() !== BankConnectionEvents::PROVIDER_CHANGED) {
            throw new ConfigurationException(sprintf(
                "Expected a '%s' event, got '%s'.",
                BankConnectionEvents::PROVIDER_CHANGED,
                $event->type()
            ));
        }

        return new self($event->data());
    }

    public function previousConnectionId(): string
    {
        return $this->str('previousConnectionId');
    }

    public function connectionId(): string
    {
        return $this->str('connectionId');
    }

    public function bankEftCode(): string
    {
        return $this->str('bankEftCode');
    }

    public function bankName(): ?string
    {
        return $this->strOrNull('bankName');
    }

    public function previousProviderCode(): ?string
    {
        return $this->strOrNull('previousProviderCode');
    }

    public function providerCode(): string
    {
        return $this->str('providerCode');
    }

    public function providerDisplayName(): ?string
    {
        return $this->strOrNull('providerDisplayName');
    }

    /** Status of the new connection (BankConnectionStatus): ACTIVE, or PENDING_SETUP when it needs more setup. */
    public function status(): string
    {
        return $this->str('status');
    }

    /** @return BankConnectionAccountLink[] */
    public function accountLinks(): array
    {
        $values = $this->data['accountLinks'] ?? [];
        if (!is_array($values)) {
            return [];
        }

        return array_values(array_map(
            static fn (array $link): BankConnectionAccountLink => new BankConnectionAccountLink($link),
            array_filter($values, 'is_array')
        ));
    }

    /** ISO-8601. */
    public function changedAt(): string
    {
        return $this->str('changedAt');
    }
}
