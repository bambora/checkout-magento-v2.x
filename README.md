# Worldline Online Checkout for Magento 2

Version 5.0.0

## System Requirements

### PHP Version

* PHP ~8.2.0, ~8.3.0, ~8.4.0, or ~8.5.0

## Supported Magento 2 versions

* **Magento Open Source and Adobe Commerce 2.4.6 and later** (2.4.6, 2.4.7, 2.4.8, 2.4.9+)
* Earlier versions (2.1.x, 2.2.x, 2.3.x, 2.4.0-2.4.5) are no longer supported

## Installation

1. Install the module with Composer:

   ```bash
   composer require bambora/module-payment-magento2
   ```

2. Enable the module and update the database:

   ```bash
   bin/magento module:enable Bambora_Online
   bin/magento setup:upgrade
   ```

3. In production mode, compile the code and deploy the static files:

   ```bash
   bin/magento setup:di:compile
   bin/magento setup:static-content:deploy
   ```

4. Flush the cache:

   ```bash
   bin/magento cache:flush
   ```

5. Configure the module in *Stores > Configuration > Sales > Payment Methods > Worldline Online Checkout*:
   enter your merchant number, the access token and secret token of your API user, and the MD5 key.
   Use the same MD5 key in the Worldline administration.

## Upgrading

Before you upgrade, read the **Upgrade notes** of the new version in [CHANGELOG.md](CHANGELOG.md).
Version 5.0.0 is a major release: among other things, the MD5 key is now required, so set it in every
store view, both in Magento and in the Worldline administration, before you upgrade.

1. Update the package, ex. `composer require bambora/module-payment-magento2:^5.0`
2. Run `bin/magento setup:upgrade` without `--keep-generated`.
3. In production mode, run `bin/magento setup:di:compile` and `bin/magento setup:static-content:deploy`.
4. Run `bin/magento cache:flush`.
5. Make a test payment, and check that the callback completed the order.

## Logs

The module logs errors and events to `var/log/bambora.log`.

## Included Payment Gateway

* Worldline Online Checkout

Documentation: <https://developer.bambora.com/europe/shopping-carts/shopping-carts/magento2>
