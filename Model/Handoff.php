<?php
declare(strict_types=1);

namespace KramKit\CheckoutStripe\Model;

use Magento\Checkout\Model\Session;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;

class Handoff
{
    private const SESSION_KEY = 'kramkit_stripe_handoff';
    private const TTL = 600;

    public function __construct(
        private readonly Session $session,
        private readonly CustomerSession $customer,
        private readonly OrderRepositoryInterface $orders,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function prepare(Quote $quote): string
    {
        $token = bin2hex(random_bytes(16));
        $this->session->setData(self::SESSION_KEY, [
            'token' => $token,
            'expires' => time() + self::TTL,
            'quote' => (int)$quote->getId(),
            'store' => (int)$quote->getStoreId(),
            'customer' => (int)$quote->getCustomerId(),
        ]);
        return $token;
    }

    public function bind(Quote $quote, OrderInterface $order): void
    {
        $handoff = $this->session->getData(self::SESSION_KEY);
        $payment = $order->getPayment();
        if (!is_array($handoff) || isset($handoff['order']) || $handoff['expires'] <= time()
            || $handoff['quote'] !== (int)$quote->getId()
            || $handoff['quote'] !== (int)$order->getQuoteId()
            || $handoff['store'] !== (int)$order->getStoreId()
            || $handoff['customer'] !== (int)$order->getCustomerId()
            || (int)$order->getEntityId() <= 0
            || !$payment || $payment->getMethod() !== StripeContinuation::METHOD
        ) {
            return;
        }

        $handoff['order'] = (int)$order->getEntityId();
        $this->session->setData(self::SESSION_KEY, $handoff);
    }

    public function claim(mixed $token): ?string
    {
        $handoff = $this->session->getData(self::SESSION_KEY);
        if (!is_string($token) || strlen($token) !== 32
            || !is_array($handoff) || empty($handoff['order']) || $handoff['expires'] <= time()
            || !hash_equals($handoff['token'], $token)
            || $handoff['store'] !== (int)$this->stores->getStore()->getId()
            || $handoff['customer'] !== (int)$this->customer->getCustomerId()
            || $handoff['quote'] !== (int)$this->session->getLastQuoteId()
            || $handoff['order'] !== (int)$this->session->getLastOrderId()
        ) {
            return null;
        }

        $order = $this->orders->get($handoff['order']);
        $payment = $order->getPayment();
        if ((int)$order->getEntityId() !== $handoff['order']
            || (int)$order->getQuoteId() !== $handoff['quote']
            || (int)$order->getStoreId() !== $handoff['store']
            || (int)$order->getCustomerId() !== $handoff['customer']
            || (string)$order->getIncrementId() !== (string)$this->session->getLastRealOrderId()
            || $order->getState() !== Order::STATE_PENDING_PAYMENT
            || !$payment || $payment->getMethod() !== StripeContinuation::METHOD
        ) {
            return null;
        }

        $sessionId = $payment->getAdditionalInformation()['checkout_session_id'] ?? null;
        $url = $this->session->getStripePaymentsCheckoutSessionURL();
        if (!is_string($sessionId) || $sessionId === ''
            || $sessionId !== $this->session->getStripePaymentsCheckoutSessionId()
            || !is_string($url) || !$this->isStripeUrl($url)
        ) {
            return null;
        }

        $this->session->unsetData(self::SESSION_KEY);
        return $url;
    }

    private function isStripeUrl(string $url): bool
    {
        return str_starts_with($url, 'https://checkout.stripe.com/')
            && !preg_match('/[\x00-\x20\x7f\\\\]/', $url);
    }
}
