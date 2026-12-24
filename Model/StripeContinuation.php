<?php
declare(strict_types=1);

namespace KramKit\CheckoutStripe\Model;

use KramKit\Checkout\Api\CartEligibilityInterface;
use KramKit\Checkout\Api\PaymentContinuationInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;
use StripeIntegration\Payments\Helper\CheckoutSession;
use StripeIntegration\Payments\Helper\Quote as StripeQuote;

class StripeContinuation implements PaymentContinuationInterface, CartEligibilityInterface
{
    public const METHOD = 'stripe_payments_checkout';

    public function __construct(
        private readonly Manager $modules,
        private readonly ScopeConfigInterface $config,
        private readonly DeploymentConfig $deployment,
        private readonly StripeQuote $stripeQuote,
        private readonly CheckoutSession $stripeSession,
        private readonly Handoff $handoff
    ) {
    }

    public function labels(): array
    {
        return [self::METHOD => (string)__('Stripe Checkout')];
    }

    public function available(string $code, int $storeId): bool
    {
        $scope = ScopeInterface::SCOPE_STORE;
        if ($code !== self::METHOD || !$this->modules->isEnabled('StripeIntegration_Payments')
            || $this->deployment->get('checkout/async')
            || !$this->config->isSetFlag('payment/stripe_payments_checkout/active', $scope, $storeId)
            || !$this->config->isSetFlag('payment/stripe_payments/active', $scope, $storeId)
            || (string)$this->config->getValue('payment/stripe_payments/payment_flow', $scope, $storeId) !== '1'
        ) {
            return false;
        }

        $basic = 'payment/stripe_payments_basic/stripe_';
        $mode = $this->config->getValue($basic . 'mode', $scope, $storeId);
        return in_array($mode, ['test', 'live'], true)
            && $this->config->isSetFlag($basic . $mode . '_pk', $scope, $storeId)
            && $this->config->isSetFlag($basic . $mode . '_sk', $scope, $storeId);
    }

    public function supports(Quote $quote, string $code): bool
    {
        return $this->available($code, (int)$quote->getStoreId())
            && (int)$quote->getId() > 0
            && $quote->getIsActive()
            && (float)$quote->getGrandTotal() > 0
            && !$quote->getIsMultiShipping()
            && !$this->stripeQuote->hasSubscriptions($quote)
            && !$this->stripeSession->isSubscriptionUpdate()
            && !$this->stripeSession->isSubscriptionReactivate();
    }

    public function prepare(Quote $quote, string $code): array
    {
        if (!$this->supports($quote, $code)) {
            throw new LocalizedException(__('This payment method is no longer available.'));
        }

        return [
            'route' => 'kramkit_stripe/checkout/redirect',
            'params' => ['handoff' => $this->handoff->prepare($quote)],
        ];
    }
}
