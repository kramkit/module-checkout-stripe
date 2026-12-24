<?php
declare(strict_types=1);

namespace KramKit\CheckoutStripe\Observer;

use KramKit\CheckoutStripe\Model\Handoff;
use KramKit\CheckoutStripe\Model\StripeContinuation;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\Data\OrderInterface;

class BindOrder implements ObserverInterface
{
    public function __construct(private readonly Handoff $handoff)
    {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        $quote = $observer->getEvent()->getData('quote');
        if ($order instanceof OrderInterface && $quote instanceof Quote
            && $order->getPayment()?->getMethod() === StripeContinuation::METHOD
        ) {
            $this->handoff->bind($quote, $order);
        }
    }
}
