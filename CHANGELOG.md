# Changelog

Changes to Worldline Online Checkout for Magento 2 (`bambora/module-payment-magento2`).

## [5.0.0]

This is a major release. Read the upgrade notes before you upgrade.

### Upgrade notes

- **The MD5 key is required.** Without it, the payment method is not shown in the checkout and callbacks
  are rejected. Set the same MD5 key in every store view in Magento and in the Worldline administration
  before you upgrade. An admin message lists the store views that are missing the key.
- **The MD5 key is saved encrypted**, like the secret token. `bin/magento setup:upgrade` encrypts the
  existing keys. A key set with `bin/magento config:set` or in `app/etc/env.php` still works.
- **New permissions for the mass actions.** Check your custom admin roles:
  - Worldline Invoice and Capture: *Invoice* (`Magento_Sales::invoice`)
  - Worldline Cancel and Void: *Cancel* (`Magento_Sales::cancel`)
  - Worldline Refund Invoice: *Credit Memos* (`Magento_Sales::creditmemo`)
- **New orders are *Pending Payment* until they are paid**, instead of *Pending*. Check integrations
  (ex. an ERP or an order export) that pick up orders with the status `pending`. Unpaid orders are
  cancelled by Magento after the *Pending Payment Order Lifetime* (8 hours by default).
- **A payment for a cancelled order puts the order on hold** when *Un-Cancel order lines* is off.
  Check the order, and void or keep the payment in the Worldline administration.
- **Rebuild the generated code.** Run `bin/magento setup:upgrade` without `--keep-generated`, and in
  production mode `bin/magento setup:di:compile`. Otherwise payments fail with "Too few arguments".
- **The CSS files are replaced by LESS files.** If your theme overrides `bamborabackend.css` or
  `bamborafrontend.css`, move the overrides to your theme's styles.
- The unused mass delete action is removed.

### Security

- Callbacks and the accept page are checked more strictly: callbacks must be signed with the MD5 key, and
  the payment is verified with the Worldline API before the order is updated.
- Orders can no longer be viewed or taken over through the accept page by other visitors.
- A paid order can no longer be paid a second time.
- Secrets and hashes are no longer written to `app/etc/config.php` or the log.

### Fixed

- Invoices and credit memos for orders with a surcharge fee when Magento Inventory (MSI) is used.
- A callback received more than once is only processed once (no duplicate invoices, emails or fees).
- An order is put on hold when the paid amount or currency does not match the order.
- *Worldline Refund Invoice* refunds the selected invoices.
- *Un-Cancel order lines* reserves the stock again with Magento Inventory, and handles bundle products.
- Rounding with *Round up* and *Round down*.
- Settings are read from the order's store view when you have more than one store view.
- The 3-D Secure name in the admin transaction history.
- A secret token set with `bin/magento config:set` or in `app/etc/env.php` works.

### Changed

- New look for the module settings, the transaction information on the admin order view and the payment
  method in the checkout. All settings are kept.
- New settings to hide the Worldline logo and the payment logos in the checkout.
- The payment logos are updated when the cart total changes.
- Requests to the Worldline API time out after 30 seconds.

### Compatibility

- Magento Open Source and Adobe Commerce 2.4.6 and later, including 2.4.9.
- PHP 8.2, 8.3, 8.4 and 8.5.
