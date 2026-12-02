<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

use Lunixi\Sdk\ApiClient;
use Lunixi\Sdk\Exception\ApiException;
use Lunixi\Sdk\Exception\ConfigurationException;

/**
 * Your payment provider connections (PaymentClient::connections()): the
 * accounts a payment can be pinned to with `routing.credentialId`.
 *
 * Call it when you set up your integration, not before each payment: a
 * connection's `credentialId` does not change for its lifetime, so keep it in
 * your configuration (for example one connection for blocked settlement and
 * one for next-day settlement). A pin with `routing.providerCode` only needs
 * no listing at all.
 *
 *   list  GET /api/v1/payments/connections[?paymentMethod=]  (step-up)
 */
final class PaymentConnectionClient
{
    private const PATH = '/api/v1/payments/connections';

    private ApiClient $api;

    public function __construct(ApiClient $api)
    {
        $this->api = $api;
    }

    /**
     * Your connections (signed, server only). `$paymentMethod` lists the
     * connections of that method only (`QR` is sent as `QR_CODE`). A code that
     * is not upper case throws ConfigurationException before sending; an
     * unknown code is a 400 `payment.method.unknown`.
     *
     * @throws ConfigurationException
     * @throws ApiException
     */
    public function list(?string $paymentMethod = null): PaymentConnectionList
    {
        $options = ['stepUp' => true];
        if ($paymentMethod !== null) {
            $options['query'] = ['paymentMethod' => PaymentMethod::normalize($paymentMethod)];
        }

        return new PaymentConnectionList($this->api->request('GET', self::PATH, null, $options));
    }
}
