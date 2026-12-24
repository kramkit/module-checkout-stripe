<?php
declare(strict_types=1);

namespace KramKit\CheckoutStripe\Controller\Checkout;

use Exception;
use KramKit\CheckoutStripe\Model\Handoff;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect as RedirectResult;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;

class Redirect implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirects,
        private readonly Handoff $handoff,
        private readonly ManagerInterface $messages
    ) {
    }

    public function execute(): RedirectResult
    {
        $result = $this->redirects->create()
            ->setHeader('Cache-Control', 'private, no-store', true)
            ->setHeader('Referrer-Policy', 'no-referrer', true);

        try {
            $url = $this->handoff->claim($this->request->getParam('handoff'));
        } catch (Exception) {
            $url = null;
        }

        if ($url !== null) {
            return $result->setUrl($url);
        }

        $this->messages->addErrorMessage(
            __('Your Stripe payment link is unavailable. If you placed an order, contact us before ordering again.')
        );
        return $result->setPath('checkout/cart');
    }
}
