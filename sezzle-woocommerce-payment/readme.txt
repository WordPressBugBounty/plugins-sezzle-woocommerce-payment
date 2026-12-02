=== Sezzle Woocommerce Payment ===
Contributors: sezzledev
Tags: sezzle, installments, payments, paylater
Requires at least: 5.6.0
Version: 7.0.3
Stable tag: 7.0.3
Tested up to: 7.2
Requires PHP: 8.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Sezzle is an alternative payment platform that increases sales and basket sizes by enabling your customers to 'buy now and pay later' with biweekly installment plans. Sezzle collects the first installment from the consumer at the time of purchase, but pays the merchant the full purchase price upfront, minus their fee. The merchant assumes no credit or fraud risk. Sezzle then schedules the additional installments to be automatically debited from the consumer every two weeks.

Sezzle is ideal for merchants that cater to young consumers, with order values typically between $50-$750, although we do accept orders up to $2,500. Sezzle increases consumers' purchasing power and is most heavily used by those without a credit card (63% of millennials do not own a credit card), or those with a very low credit limit on their card. However, a wide range of consumers use Sezzle, both in terms of age and financial situation.

Our extension includes a payment gateway, which will enable Sezzle as a payment option in your checkout. Once a customer selects Sezzle as their payment option, they are redirected to our secure checkout, after which they are taken back to your store to view purchase details. The extension also includes a widget that displays a dynamic installment amount on your product and cart pages, which is proven to increase conversions and basket sizes.


## Installation

1. Signup for Sezzle at https://dashboard.sezzle.com/merchant/signup/. Login to your dashboard and keep your API Keys page open. You will need it in step `5`.
2. Make sure you have WooCommerce plugin installed.
3. Install the Sezzle Payment plugin and activate.
4. Go to admin > WooCommerce > Settings > Payments > Sezzle.
5. Fill the form according to the instructions given in the form and save it.
    - For more information, please visit [Sezzle Docs](https://docs.sezzle.com/docs/plugins/woocommerce).

### Your store is ready to use Sezzle as a payment gateway.

== Screenshots ==

1. Installment messaging and the Express Checkout button on a product page
2. Cart page widget and Express Checkout button
3. Sezzle at checkout, with the installment plan
4. The redesigned Sezzle settings page
5. Express Checkout button settings for the product and cart pages

== Changelog ==

= 7.0.3 =
New features:
* Sezzle Ads configuration added to display Sezzle promo on the order confirmation page. Merchant must be enrolled in the Sezzle program for the option to become visible.

Enhancements:
* Stronger log redaction of merchant credentials and shopper personal data
* Logs sent to Sezzle are redacted again prior to upload, including lines written by earlier plugin versions and the WordPress fatal error log, and only the newest 2 MB of each log is sent (filterable with sezzle_log_upload_max_bytes)

= 7.0.2 =
Bug fixes:
* FIX: On Checkout Block stores, an approved Sezzle payment is no longer left uncaptured with "Unable to find the order for this payment" when the checkout page is reloaded or updated while the shopper is on Sezzle
* FIX: With "Create order post checkout completion" on, an approved Sezzle payment is no longer rejected with "Unable to find the Sezzle checkout for this order" or "Order reference ID not matching" when another checkout request overwrote the shopper's session
* FIX: With "Create order post checkout completion" on, when the WooCommerce order can't be created after the shopper approves (e.g. a coupon usage limit or a shipping method check), the Sezzle authorization is released instead of being left uncaptured
* FIX: With "Create order post checkout completion" on, when a shopper has checkout open in several tabs or windows, only the first order they complete is kept; a Sezzle checkout started before it is released instead of creating a second order
* FIX: When a shopper approves more than one Sezzle checkout for the same order (several tabs, or a restarted checkout), the return captures the checkout the shopper finished, a later one can still complete the order if an earlier one's capture was rejected, and the order's other approved checkouts are released once it is paid, so an order is captured once and refunds go to the captured checkout

= 7.0.1 =
Enhancements:
* When authorized orders fail to capture, detailed logs are sent to Sezzle (shopper PII redacted)

Bug fixes:
* FIX: With "Create order post checkout completion" on, CAPTCHA plugin passes
* FIX: With "Create order post checkout completion" on, shopper account creation is validated and completed prior to being redirected to Sezzle

= 7.0.0 =
New features:
* Express Checkout on product pages: shoppers can check out a single product with Sezzle, and their cart is restored afterward
* Express Checkout button style customizations
* Cart Page Widget option
* "Settings" link on the Plugins screen
* French translations

Enhancements:
* Redesigned Sezzle settings page, grouped into clear sections, with required API key fields marked
* Merchant ID now fills in automatically when saving valid API keys
* Sezzle widgets and Express Checkout buttons now work on block-based themes
* Installment messaging customized for the shopper's country
* Faster pages: fewer background calls to Sezzle, and a slow Sezzle response can no longer hold up your store
* Clearer logs for troubleshooting, with API keys and shopper personal details no longer written to them

Bug fixes:
* FIX: Express Checkout orders now record the shipping method the shopper picked as a real WooCommerce shipping line
* FIX: Express Checkout no longer leaves duplicate, orphaned or underpaid orders
* FIX: Express Checkout now works on multi-currency stores: payments are charged in the shopper's selected currency instead of failing or being captured in the wrong currency
* FIX: If Sezzle can't confirm a capture, the order is put On Hold with a note to check your Sezzle Merchant Dashboard, instead of being marked paid or failed
* FIX: A refund Sezzle rejects is now shown as a failed refund with the reason, instead of an error
* FIX: Express Checkout settings are no longer switched off when Sezzle is temporarily unreachable
* FIX: If your API keys stop working, Sezzle switches itself off and shows an admin notice that stays until you dismiss it or save working keys

Deprecations and changes:
* Sezzle is offered only to shoppers in the United States, Canada and U.S. territories. The "Payment option availability in other countries" setting was removed
* Removed the payment method Title setting; Sezzle always appears as "Sezzle" at checkout
* Removed the "Sync Orders" (analytical data sync) setting
* The two Order Total Container class name settings are replaced by a single Order Total Container Selector; existing values are migrated automatically

= 6.1.9 =
* Capture shipping method in order details when "Create order post checkout completion" is enabled and there are no additional fees
* Express checkout subfeature: Do not require shipping methods if merchant does not ship
* Express checkout subfeature: Customize button placement on cart page

= 6.1.8 =
* Resolve small edge case re: Undefined property: stdClass::$captures

= 6.1.7 = 
* Resolve capture issue where some third-party plugin fees were being duplicated in previous version

= 6.1.6 = 
* Resolve capture issue related to third-party plugins when Create Order Post Checkout Completion is enabled
* Send logs to Sezzle if standard checkout results in totals mismatch
* Disable express checkout if merchant removed from feature-flag
* Only load installment-widget code on Checkouts page

= 6.1.5 = 
* Further improve caching mechanism to reduce API calls and improve performance in multi-worker environment
* Load Express checkout button loading handle async await functionality from checkout SDK
* Lazy load scripts on product, cart, and checkout pages
* Restrict API calls on cache misses to only cart, checkout, and admin settings pages
* Forward WooCommerce order details to Sezzle on callback error for troubleshooting
* Prevent redundantly logging calls to /log endpoint

= 6.1.4 =
* FIX: Prevent duplicate metadata record which led to uncaptured issue for abandoned cart retries

= 6.1.3 =
* FIX: Improve express checkout button styling
* Improve logging
* Improved caching strategy

= 6.1.2 =
* FIX: Save and display billing address for express checkout orders
* FIX: Save payment method title for table view
* FIX: Reduce unnecessary API calls to Sezzle for authentication and feature flag
* FIX: Increase cache storage for improved performance

= 6.1.1 =
* FIX: Check feature flag response

= 6.1.0 =
* Add Express Checkout feature (feature flagged for limited release)

= 6.0.3 =
* FIX: Remedy installment widget issue where sezzle-modal-overlay is undefined

= 6.0.2 =
* FIX: add new files not saved in previous deployment

= 6.0.1 =
* FIX: update PHP required version

= 6.0.0 =
* Now using Sezzle Gateway v2 API

= 5.0.16 =
* FIX: Duplicate order on hitting complete URL when "Create order post checkout completion".
* FIX: Order gets created even if the order amount changes.

= 5.0.15 =
* FIX: Page editing issues.

= 5.0.14 =
* Widget config updated.

= 5.0.13 =
* Widget config updated.

= 5.0.12 =
* Checkouts will not be created when "Create order post checkout completion" is turned off.
* FIX: User not redirected to unauth page when api keys are not correct.

= 5.0.11 =
* FIX: Multiple pages broken in older WordPress versions due to CartCheckoutUtils not found.

= 5.0.10 =
* FIX: Checkout page issues for merchants that do not have yet saved the installment widget settings in their system.

= 5.0.9 =
* Added checkout blocks support.
* "Create order post checkout completion" functionality will only work with standard classic checkout not checkout blocks.
* Merchant needs to enable Sezzle from settings after installation as it will be default disabled after it is installed.

= 5.0.8 =
* FIX: Interval server error while checking out in instances where PHP version less that 8 is used.

= 5.0.7 =
* FIX: Price mismatch between WooCommerce and Sezzle.

= 5.0.6 =
* Setting correct data type for checkout request line item quantity.

= 5.0.5 =
* Send last day merchant orders only if existed.

= 5.0.4 =
* Handle exception and show error message on API keys validation failed during settings save.
* Reversed the order of the API keys in the configuration.
* Remove variable type to support PHP<=7.

= 5.0.3 =
* Support High Performance Order Storage(HPOS).

= 5.0.2 =
* FIX: Class name conflict.

= 5.0.1 =
* FIX: Error completing Sezzle checkout.

= 5.0.0 =
* Create order after Sezzle checkout is completed through "Create order post checkout completion" configuration.
* Removal of EU support.

= 4.0.10 =
* Resolve woocommerce sniff errors.

= 4.0.9 =
* Send shopper to Sezzle checkout unauth URL if authentication is unsuccessful during checking out.

= 4.0.8 =
* Send admin configuration details to sezzle.

= 4.0.7 =
* Replaced installment widget static JS with CDN JS.

= 4.0.6 =
* FIX: Widget default configurations updated.

= 4.0.5 =
* FIX: Order total rounding.

= 4.0.4 =
* FIX: Checkout widget not appearing on shipping option change.

= 4.0.3 =
* Sending platform and plugin details(name and version) to Sezzle for tracking/debugging purpose.

= 4.0.2 =
* Plugin description updated.

= 4.0.1 =
* WordPress 5.9 and WooCommerce 6.1.1 compatibility added.

= 4.0.0 =
* FEATURE: Multi site support.

= 3.1.15 =
* MODIFY: Updated the description to showcase US, CA and EU.
* MODIFY: Update FR translations

= 3.1.14 =
* FEATURE: Add support for internationalization
* FEATURE: Add translation support for DE, ES and FR languages

= 3.1.13 =
* FEATURE: Add support for internationalization
* FEATURE: Add translation support for DE, ES and FR languages

= 3.1.12 =
* MODIFY: Sending Sezzle checkout URL to WooCommerce for instant redirection to Sezzle Checkout.

= 3.1.11 =
* FIX: Merchants receiving error "Sezzle: Unable to authenticate." on WooCommerce plugin.

= 3.1.10 =
* FIX: Checkout breaking while WooCommerce PayPal Payments is active.

= 3.1.9 =
* FIX: Sezzle URL Fix.

= 3.1.8 =
* FEATURE: Default Widget configs.

= 3.1.7 =
* FIX: Complete URL mismatch for multi network sites like https://example.com/ca/fr etc.
* FIX: Gateway region management improvisation.

= 3.1.6 =
* FEATURE: Compatibility for EU region.
* FEATURE: Widget Script will not be served if merchant id is missing.

= 3.1.5 =
* FIX: Assigning order currency to checkout and refund.
* FEATURE: Ability to turn on/off syncing analytical data.

= 3.1.4 =
* FIX: Sqaure and Stripe Payment Method Form blocking.
* FEATURE: Ability to turn on/off installment widget plan from Sezzle settings.

= 3.1.3 =
* FIX: Multiple Installment Widget.

= 3.1.2 =
* FEATURE: Installment Plan Widget under Sezzle Payment Option in Checkout Page.
* FIX: Admin check added in gateway hiding function.

= 3.1.1 =
* FIX: Failing of sudden orders being already captured.
* FEATURE: Ability to turn on/off logging.

= 3.1.0 =
* MODIFY: Transaction Mode added instead of Sezzle API URL.

= 3.0.5 =
* FIX: Undefined index:Authorization during redirection to Sezzle.

= 3.0.4 =
* MODIFY: Updated User Guide.

= 3.0.3 =
* MODIFY: Updated Widget Script URL.

= 3.0.2 =
* FIX: Order key property access through function instead of direct access.

= 3.0.1 =
* FIX: Return URL from Sezzle Checkout changed to Checkout URL of merchant website.
* FEATURE: Added logs for checking API functions.
* FIX: Check payment capture status before capturing the payment so that already captured orders does not fall into the process.

= 3.0.0 =
* FIX: Downgraded to previous stable version due to some conflicts arising in few versions.
* MODIFY: Delayed capture has been removed.
* MODIFY: Widget in Cart has been removed.

= 2.0.9 =
* FIX: Added check to include settings class when not available.

= 2.0.8 =
* MODIFY: Wordpress support version has been changed to 4.4.0 or higher.

= 2.0.7 =
* FEATURE: Hiding of Sezzle Pay based on cart total.
* FEATURE: Sezzle Widget and Sezzle Payment merged into one plugin.
* FIX : Amount converted to cents while refund.

= 2.0.6 =
* FIX: Page hanging issue during order status change for other payment methods.

= 2.0.5 =
* FIX: Security fix and quality improvements.

= 2.0.4 =
* FEATURE: Delayed Capture.
* FEATURE: Sezzle Widget for Cart Page.
* FEATURE: New settings for managing Sezzle Widget.
