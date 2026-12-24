<?php
declare(strict_types=1);

namespace KramKit\CheckoutStripe\Test\Unit;

use KramKit\CheckoutStripe\Model\Handoff;
use KramKit\CheckoutStripe\Model\StripeContinuation;
use KramKit\CheckoutStripe\Observer\BindOrder;
use Magento\Checkout\Model\Session;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Session\Storage;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderPaymentInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

class HandoffTest extends TestCase
{
    private const URL = 'https://checkout.stripe.com/c/pay/cs_test_example#example';
    private Session $session;

    #[DataProvider('owners')]
    public function testOrderPlacementBindsTheBrowserToItsStripeSession(?int $customerId): void
    {
        $quote = $this->quote($customerId);
        $order = $this->order(customerId: $customerId);
        $handoff = $this->handoff($order, $customerId);
        $token = $handoff->prepare($quote);

        self::assertNull($handoff->claim($token));
        $observer = new BindOrder($handoff);
        $observer->execute(new Observer(['event' => new Event(['quote' => $quote, 'order' => $order])]));
        self::assertNull($handoff->claim(str_repeat('x', 32)));
        self::assertSame(self::URL, $handoff->claim($token));
        self::assertNull($handoff->claim($token));
    }

    public static function owners(): iterable
    {
        yield 'guest' => [null];
        yield 'customer' => [8];
    }

    public function testOtherOrderOrSupersededHandoffCannotRedirect(): void
    {
        $quote = $this->quote();
        $order = $this->order();
        $handoff = $this->handoff($order);
        $older = $handoff->prepare($quote);
        $token = $handoff->prepare($quote);
        $handoff->bind($quote, $this->order(method: 'checkmo'));
        $handoff->bind($quote, $this->order(quoteId: 99));
        $handoff->bind($quote, $this->order(orderId: 92));

        self::assertNull($handoff->claim($older));
        self::assertNull($handoff->claim($token));
        self::assertNull($handoff->claim([$token]));
    }

    #[DataProvider('unauthorizedHandoffs')]
    public function testInvalidHandoffsFailClosed(string $changed, mixed $value): void
    {
        $quote = $this->quote();
        $order = $this->order(
            state: $changed === 'state' ? $value : Order::STATE_PENDING_PAYMENT,
            orderId: $changed === 'persistedOrder' ? $value : 91,
            sessionId: $changed === 'orderSession' ? $value : 'cs_test_example'
        );
        $handoff = $this->handoff(
            $order,
            customerId: $changed === 'customer' ? $value : null,
            storeId: $changed === 'store' ? $value : 3
        );
        $token = $handoff->prepare($quote);
        $handoff->bind($quote, $this->order());

        if ($changed === 'expiry') {
            $stored = $this->session->getData('kramkit_stripe_handoff');
            $stored['expires'] = $value;
            $this->session->setData('kramkit_stripe_handoff', $stored);
        } elseif (!in_array($changed, ['state', 'persistedOrder', 'orderSession', 'customer', 'store'], true)) {
            $this->session->$changed($value);
        }

        self::assertNull($handoff->claim($token));
    }

    public static function unauthorizedHandoffs(): iterable
    {
        yield 'expired' => ['expiry', 1];
        yield 'different customer' => ['customer', 8];
        yield 'different store' => ['store', 4];
        yield 'different quote' => ['setLastQuoteId', 43];
        yield 'different latest order' => ['setLastOrderId', 92];
        yield 'different increment ID' => ['setLastRealOrderId', '000000092'];
        yield 'different persisted order' => ['persistedOrder', 92];
        yield 'paid order' => ['state', Order::STATE_PROCESSING];
        yield 'canceled order' => ['state', Order::STATE_CANCELED];
        yield 'different Stripe session' => ['orderSession', 'cs_test_other'];
        yield 'missing Stripe session' => ['orderSession', ''];
        yield 'missing URL' => ['setStripePaymentsCheckoutSessionURL', null];
        yield 'non-Stripe URL' => ['setStripePaymentsCheckoutSessionURL', 'https://example.test/'];
        yield 'Stripe lookalike' => ['setStripePaymentsCheckoutSessionURL', 'https://checkout.stripe.com.example.test/'];
        yield 'insecure URL' => ['setStripePaymentsCheckoutSessionURL', 'http://checkout.stripe.com/'];
        yield 'header injection' => ['setStripePaymentsCheckoutSessionURL', self::URL . "\r\nLocation: https://example.test/"];
    }

    private function handoff(OrderInterface $order, ?int $customerId = null, int $storeId = 3): Handoff
    {
        $this->session = (new ReflectionClass(Session::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Session::class, 'storage'))->setValue($this->session, new Storage());
        $this->session->setLastQuoteId(42)
            ->setLastOrderId(91)
            ->setLastRealOrderId('000000091')
            ->setStripePaymentsCheckoutSessionId('cs_test_example')
            ->setStripePaymentsCheckoutSessionURL(self::URL);
        $customer = $this->createStub(CustomerSession::class);
        $customer->method('getCustomerId')->willReturn($customerId);
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('get')->willReturn($order);
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn($storeId);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);

        return new Handoff($this->session, $customer, $orders, $stores);
    }

    private function quote(?int $customerId = null): Quote
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(42);
        $quote->method('getStoreId')->willReturn(3);
        $quote->method('__call')->willReturnMap([['getCustomerId', [], $customerId]]);
        return $quote;
    }

    private function order(
        ?int $customerId = null,
        int $orderId = 91,
        int $quoteId = 42,
        string $state = Order::STATE_PENDING_PAYMENT,
        string $method = StripeContinuation::METHOD,
        string $sessionId = 'cs_test_example'
    ): OrderInterface {
        $payment = $this->createStub(OrderPaymentInterface::class);
        $payment->method('getMethod')->willReturn($method);
        $payment->method('getAdditionalInformation')->willReturn(['checkout_session_id' => $sessionId]);
        $order = $this->createStub(OrderInterface::class);
        $order->method('getEntityId')->willReturn($orderId);
        $order->method('getQuoteId')->willReturn($quoteId);
        $order->method('getStoreId')->willReturn(3);
        $order->method('getCustomerId')->willReturn($customerId);
        $order->method('getIncrementId')->willReturn('000000091');
        $order->method('getState')->willReturn($state);
        $order->method('getPayment')->willReturn($payment);
        return $order;
    }
}
