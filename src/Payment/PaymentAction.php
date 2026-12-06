<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Payment;

/**
 * What the buyer must do to complete a payment (`data.action`). Present while
 * the payment waits for the buyer; confirm or resend with id().
 */
final class PaymentAction
{
    /** @var array<string,mixed> */
    private array $data;

    /** @param array<string,mixed> $data */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /** `act_…` (card 3D Secure: `3ds_<paymentId>`). */
    public function id(): string
    {
        return (string) ($this->data['id'] ?? '');
    }

    /** One of the PaymentActionType::* values. */
    public function type(): string
    {
        return (string) ($this->data['type'] ?? '');
    }

    /** ISO 8601. */
    public function expiresAt(): string
    {
        return (string) ($this->data['expiresAt'] ?? '');
    }

    /** OTP: masked phone or address the code was sent to. */
    public function maskedTarget(): ?string
    {
        $target = $this->data['otp']['maskedTarget'] ?? null;

        return is_string($target) && $target !== '' ? $target : null;
    }

    /** Send `consentAccepted: true` with the confirm. */
    public function consentRequired(): bool
    {
        return ($this->data['consent']['required'] ?? false) === true;
    }

    public function consentUrl(): ?string
    {
        $url = $this->data['consent']['url'] ?? null;

        return is_string($url) && $url !== '' ? $url : null;
    }

    /** REDIRECT: the page to send the buyer to. */
    public function redirectUrl(): ?string
    {
        $url = $this->data['redirect']['url'] ?? null;

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * REDIRECT of a payment that can continue on the buyer's phone: short link
     * for a QR code — url, expiresAt (ISO 8601), status (WAITING |
     * HANDOFF_OPENED). Draw the QR from url on computers, tablets and devices;
     * on a phone send the buyer to redirectUrl() instead.
     *
     * @return array{url:string,expiresAt:string,status:string}|null
     */
    public function handoff(): ?array
    {
        $handoff = $this->data['handoff'] ?? null;
        if (!is_array($handoff) || !is_string($handoff['url'] ?? null) || $handoff['url'] === '') {
            return null;
        }

        return [
            'url' => $handoff['url'],
            'expiresAt' => (string) ($handoff['expiresAt'] ?? ''),
            'status' => (string) ($handoff['status'] ?? 'WAITING'),
        ];
    }

    /** @return MethodInputField[] INPUT: the fields to send as confirm `fields`. */
    public function inputFields(): array
    {
        $fields = $this->data['input']['fields'] ?? [];

        return array_map(
            static fn ($field): MethodInputField => new MethodInputField(is_array($field) ? $field : []),
            array_values(is_array($fields) ? $fields : [])
        );
    }

    /**
     * Amount the buyer pays including fees and tax, minor units:
     * amount, feeTotal, taxTotal, buyerTotalCharge, currency.
     *
     * @return array<string,int|string>|null
     */
    public function charge(): ?array
    {
        $charge = $this->data['charge'] ?? null;

        return is_array($charge) ? $charge : null;
    }

    public function maskedBusinessName(): ?string
    {
        $name = $this->data['maskedBusinessName'] ?? null;

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * DISPLAY of a BANK_TRANSFER payment: the transfer instruction to show the
     * buyer — bankCode, bankName, holderName, iban, amountMinor, currency,
     * paymentCode (to be written in the description), expiresAt, otherBank.
     *
     * @return array<string,mixed>|null
     */
    public function bankTransfer(): ?array
    {
        $instruction = $this->data['bankTransfer'] ?? null;

        return is_array($instruction) ? $instruction : null;
    }

    /**
     * APP_APPROVAL of Request to Pay (OPEN_BANKING): the bank that received the
     * payment request — bankCode, bankName, maskedIban, expiresAt. The buyer
     * approves in the banking app; nothing is confirmed.
     *
     * @return array<string,string>|null
     */
    public function appApproval(): ?array
    {
        $approval = $this->data['appApproval'] ?? null;

        return is_array($approval) ? $approval : null;
    }

    /**
     * APP_APPROVAL of MOBILE_BILLING: the operator sent an approval SMS to the
     * buyer's line — maskedTarget, expiresAt. The buyer approves by replying to
     * the message; nothing is confirmed.
     *
     * @return array<string,string>|null
     */
    public function smsApproval(): ?array
    {
        $approval = $this->data['smsApproval'] ?? null;

        return is_array($approval) ? $approval : null;
    }

    /** The provider asked for strong authentication (information only). */
    public function stepUpRequired(): bool
    {
        return ($this->data['stepUpRequired'] ?? false) === true;
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->data;
    }
}
