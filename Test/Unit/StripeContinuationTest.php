<?php
declare(strict_types=1);

namespace KramKit\CheckoutStripe\Test\Unit;

use KramKit\CheckoutStripe\Model\Handoff;
use KramKit\CheckoutStripe\Model\StripeContinuation;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StripeIntegration\Payments\Helper\CheckoutSession;
use StripeIntegration\Payments\Helper\Quote as StripeQuote;

class StripeContinuationTest extends TestCase
{
    public function testListsOnlyHostedModeAndUsesTheQuoteStoreSettings(): void
    {
        $provider = $this->provider();
        $method = StripeContinuation::METHOD;

        self::assertSame([$method => 'Stripe Checkout'], $provider->labels());
        self::assertTrue($provider->available($method, 3));
        self::assertFalse($provider->available($method, 4));
        self::assertFalse($provider->available($method, 5));
        self::assertFalse($provider->available($method, 6));
        self::assertFalse($provider->available($method, 7));
        self::assertFalse($provider->available($method, 8));
        self::assertTrue($provider->available($method, 9));
        self::assertFalse($provider->available($method, 10));
        self::assertFalse($provider->available('stripe_payments', 3));
        self::assertFalse($provider->available('stripe_payments_wcs', 3));
        self::assertFalse($provider->available('stripe_payments_bank_transfers', 3));
        self::assertFalse($this->provider(enabled: false)->available($method, 3));
        self::assertFalse($this->provider(asynchronous: true)->available($method, 3));
    }

    public function testPreparationReturnsOnlyTheLocalHandoff(): void
    {
        $quote = $this->quote();
        $handoff = $this->createMock(Handoff::class);
        $handoff->expects($this->once())->method('prepare')->with($quote)->willReturn('ticket');

        self::assertSame(
            ['route' => 'kramkit_stripe/checkout/redirect', 'params' => ['handoff' => 'ticket']],
            $this->provider(handoff: $handoff)->prepare($quote, StripeContinuation::METHOD)
        );
    }

    #[DataProvider('ineligibleQuotes')]
    public function testIneligibleQuotesCannotPrepareHandoff(
        bool $active,
        float $total,
        bool $multishipping,
        bool $subscription,
        bool $update,
        bool $reactivate
    ): void {
        $handoff = $this->createMock(Handoff::class);
        $handoff->expects($this->never())->method('prepare');
        $provider = $this->provider(
            handoff: $handoff,
            subscription: $subscription,
            update: $update,
            reactivate: $reactivate
        );
        $quote = $this->quote($active, $total, $multishipping);

        self::assertFalse($provider->supports($quote, StripeContinuation::METHOD));
        $this->expectException(LocalizedException::class);
        $provider->prepare($quote, StripeContinuation::METHOD);
    }

    public static function ineligibleQuotes(): iterable
    {
        yield 'inactive' => [false, 35, false, false, false, false];
        yield 'zero total' => [true, 0, false, false, false, false];
        yield 'multishipping' => [true, 35, true, false, false, false];
        yield 'subscription' => [true, 35, false, true, false, false];
        yield 'subscription update' => [true, 35, false, false, true, false];
        yield 'subscription reactivation' => [true, 35, false, false, false, true];
    }

    private function provider(
        bool $enabled = true,
        bool $asynchronous = false,
        bool $subscription = false,
        bool $update = false,
        bool $reactivate = false,
        ?Handoff $handoff = null
    ): StripeContinuation {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturnMap([['StripeIntegration_Payments', $enabled]]);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(static fn ($path, $scope, $store): bool =>
            $scope === 'store' && (
                ($path === 'payment/stripe_payments_checkout/active' && $store !== 5)
                || ($path === 'payment/stripe_payments/active' && $store !== 6)
                || ($path === 'payment/stripe_payments_basic/stripe_test_pk' && !in_array($store, [7, 9], true))
                || ($path === 'payment/stripe_payments_basic/stripe_test_sk' && !in_array($store, [8, 9], true))
                || (in_array($path, [
                    'payment/stripe_payments_basic/stripe_live_pk',
                    'payment/stripe_payments_basic/stripe_live_sk',
                ], true) && $store === 9)
            )
        );
        $config->method('getValue')->willReturnCallback(
            static fn ($path, $scope, $store) => match ([$path, $scope]) {
                ['payment/stripe_payments/payment_flow', 'store'] => $store === 4 ? '0' : '1',
                ['payment/stripe_payments_basic/stripe_mode', 'store'] => match ($store) {
                    9 => 'live',
                    10 => null,
                    default => 'test',
                },
                default => null,
            }
        );
        $deployment = $this->createStub(DeploymentConfig::class);
        $deployment->method('get')->willReturnCallback(static fn ($path) => $path === 'checkout/async' && $asynchronous);
        $stripeQuote = $this->createStub(StripeQuote::class);
        $stripeQuote->method('hasSubscriptions')->willReturn($subscription);
        $stripeSession = $this->createStub(CheckoutSession::class);
        $stripeSession->method('isSubscriptionUpdate')->willReturn($update);
        $stripeSession->method('isSubscriptionReactivate')->willReturn($reactivate);

        return new StripeContinuation(
            $modules,
            $config,
            $deployment,
            $stripeQuote,
            $stripeSession,
            $handoff ?? $this->createStub(Handoff::class)
        );
    }

    private function quote(bool $active = true, float $total = 35, bool $multishipping = false): Quote
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(42);
        $quote->method('getStoreId')->willReturn(3);
        $quote->method('getIsActive')->willReturn($active);
        $quote->method('__call')->willReturnMap([
            ['getGrandTotal', [], $total],
            ['getIsMultiShipping', [], $multishipping],
        ]);
        return $quote;
    }
}
