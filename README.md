# KramKit Checkout – Stripe

Optional add-on for KramKit Checkout 0.6.2 or a later 0.6 release and the official Stripe Payments connector for Adobe Commerce and Magento Open Source. Supports the **Redirect customers to Stripe Checkout** payment flow for one-time purchases in standard checkout. Placement uses Stripe's `stripe_payments_checkout` Magento method. Shoppers enter their payment details on `checkout.stripe.com`.

The connector creates the Stripe Checkout Session when Magento places the order. The add-on uses a single-use handoff tied to the shopper's Magento session and order. The handoff adds no storefront scripts, card fields, or additional Stripe API requests. Stripe's connector continues to handle the return from payment, cancellation, refunds, webhooks, and order status.

## Install with Composer

This release candidate is for staging and provider sandbox testing. From your staging Magento project root, install the exact candidate with Composer.

```sh
composer require 'kramkit/module-checkout-stripe:0.1.0-rc.1'
```

## Requirements

- KramKit Checkout 0.6.2 or a later 0.6 release and its Magento and PHP requirements.
- The official Stripe Payments 4.7.1 connector (`StripeIntegration_Payments`). The Composer package for the Magento component is `stripe/module-payments`. Use the 4.7.1 release line and retest the adapter before updating the connector.
- Stripe Checkout on the standard Stripe-hosted domain and immediate Magento order placement. Checkout with an embedded Payment Element, Express Checkout, separate bank transfers, subscription carts, multishipping, and Adobe Commerce AsyncOrder are outside this adapter's scope.

## Installation

Install and configure the official connector first. The Marketplace installer uses `stripe/stripe-payments`. If installing the [official 4.7.1 archive](https://raw.githubusercontent.com/stripe/stripe-magento2-releases/master/stripe-magento2-4.7.1.tgz) under `app/code`, install a compatible Stripe PHP library. The 4.7.1 connector declares a minimum of 20.1.0.

Install the add-on through your Composer repository, or copy this directory to `app/code/KramKit/CheckoutStripe`. Enable it and run Magento's normal upgrade steps.

```bash
bin/magento module:enable KramKit_CheckoutStripe
bin/magento setup:upgrade
bin/magento cache:clean
```

In production mode, follow your standard dependency compilation and deployment process. See the [official Stripe installation guide](https://docs.stripe.com/use-stripe-apps/adobe-commerce/payments/install).

## Configuration and validation

1. In **Stores → Configuration → Sales → Payment Methods → Stripe**, choose the intended store view. Connect a Stripe sandbox and set the connector to test mode.
2. Under **Payments**, enable Stripe for standard checkout and set **Payment flow** to **Redirect customers to Stripe Checkout**.
3. In **Stores → Configuration → Sales → KramKit Checkout → General → Supported payment methods**, select **Stripe Checkout**. Magento and Stripe still determine which carts and payment methods qualify.
4. With an eligible cart, place a guest order and a customer order. Confirm that each opens its own Stripe Checkout Session. Use a [Stripe test payment method](https://docs.stripe.com/testing) and verify the confirmation page, the eventual order state, and the Stripe webhook.
5. In a separate attempt, use Stripe Checkout's back control and verify the connector's cart restoration. Switch another store view to the embedded flow and confirm that the KramKit hosted option is unavailable there.

See the [official Stripe configuration guide](https://docs.stripe.com/use-stripe-apps/adobe-commerce/payments/configuration) for sandbox and webhook setup.

## Third-party software

KramKit develops this extension independently. Product names identify compatible services and software. The trademarks belong to their respective owners. References to these products do not imply sponsorship or endorsement. The [MIT license](LICENSE) covers KramKit code. Each external package or service retains its own terms.
