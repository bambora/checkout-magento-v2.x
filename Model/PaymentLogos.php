<?php
namespace Bambora\Online\Model;

/**
 * The logos of the payment type and wallet used for a Worldline transaction
 *
 * The logos are saved on the payment when the payment is authorized, so the payment information
 * can show them on every page without calling the Worldline API.
 */
class PaymentLogos
{
    /**
     * Key of the logos in the additional information of the payment
     */
    public const ADDITIONAL_INFORMATION_KEY = 'bambora_payment_logos';

    private const LOGO_URL = 'https://static.bambora.com/assets/paymentlogos/%s.svg';

    private const WALLET_LOGOS = [
        'MobilePay' => ['13', 'MobilePay'],
        'Vipps' => ['14', 'Vipps'],
        'GooglePay' => ['22', 'Google Pay'],
        'ApplePay' => ['21', 'Apple Pay'],
    ];

    /**
     * Get the logos of a transaction
     *
     * @param \Bambora\Online\Model\Api\Checkout\Response\Models\Transaction $transaction
     * @return array<int, array{id: string, name: string}>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- pure helper without dependencies
    public static function fromTransaction($transaction)
    {
        $information = $transaction->information ?? null;
        if (empty($information->paymenttypes) || !is_array($information->paymenttypes)) {
            return [];
        }

        $paymentType = $information->paymenttypes[0];
        $logos = [];
        if (isset($paymentType->groupid) && $paymentType->groupid !== '') {
            $logos[] = ['id' => (string)$paymentType->groupid, 'name' => (string)$paymentType->displayName];
        }
        if (!empty($information->wallets) && is_array($information->wallets)) {
            $walletName = (string)$information->wallets[0]->name;
            if (isset(self::WALLET_LOGOS[$walletName])) {
                [$id, $name] = self::WALLET_LOGOS[$walletName];
                $logos[] = ['id' => $id, 'name' => $name];
            }
        }

        return $logos;
    }

    /**
     * Get the logos saved on a payment, with their urls
     *
     * Orders paid before the logos were saved have no logos.
     *
     * @param \Magento\Payment\Model\InfoInterface $payment
     * @return array<int, array{src: string, alt: string}>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- pure helper without dependencies
    public static function fromPayment($payment)
    {
        $logos = $payment->getAdditionalInformation(self::ADDITIONAL_INFORMATION_KEY);
        if (!is_array($logos)) {
            return [];
        }

        $result = [];
        foreach ($logos as $logo) {
            // Only logo ids from Worldline are used in the url.
            if (!is_array($logo) || !isset($logo['id']) || !ctype_digit((string)$logo['id'])) {
                continue;
            }
            $result[] = [
                'src' => sprintf(self::LOGO_URL, $logo['id']),
                'alt' => (string)($logo['name'] ?? ''),
            ];
        }

        return $result;
    }
}
