# Airsoft Defence for WooCommerce

This plugin captures a buyer’s Airsoft Defence member reference at checkout, checks submitted orders through the PHP Airsoft Defence Connector, and displays the result to retailer staff. The order panel retains the initial result and every manual recheck. It leaves payment, order status, refunds, and fulfilment decisions to WooCommerce and the retailer.

This repository contains the source for **0.5.7**, prepared for WordPress.org review. See the [WordPress readme](airsoft-defence-for-woocommerce/readme.txt) for the changelog and external-service disclosures.

## Install and test on Demo

1. With WooCommerce installed and active, go to **Plugins → Add New → Upload Plugin** in WordPress. Upload the installable `airsoft-defence-for-woocommerce.zip` and activate the plugin. If you cloned the repository, see [Build from source](#build-from-source) to create the installable ZIP.
2. Go to **WooCommerce → Airsoft Defence**. On the **Demo** card, click **Connect to Airsoft Defence**. Sign in, complete any required 2FA, and approve the Demo retailer store you want to use.
3. Click **Return to your integration** on Airsoft Defence, then **Finish connection** in the same WordPress administrator session. Click **Test connection** on the Demo card.
4. On a staging WooCommerce site, click **Use Demo for checkout** and place a test order with a Demo member ID. Check the result and manual recheck in the order view. Use a test payment method and test customer data.

## Switch to Production

Connect the **Production** card using the Production retailer account, then test that connection. Click **Use Production for checkout** when you are ready. The banner above the cards shows which environment handles new orders. Each card can be connected, tested or disconnected independently, with its own installation, credentials and store.

The environment is saved with an order at checkout. Rechecks go back to that saved environment and store. A switch never sends a Demo order's member reference to Production. An older order without a recorded environment needs a staff member to choose its environment before checking. During an upgrade, a saved single connection stays with the environment previously active.

The plugin passes the selected environment explicitly to the PHP Connector. That setting takes precedence over the SDK's config.php and AIRSOFT_DEFENCE_ENV. Test connection verifies the selected slot without switching checkout or looking up a buyer. For a hosted connection it refreshes the OAuth credentials, which also checks that the retailer still has access to its selected store.

## Connection requirements

Hosted connection needs a public HTTPS WordPress callback and hosted retailer setup to be available on the selected Airsoft Defence environment. If an environment still uses the earlier API, expand **Manual OAuth setup** on its card. Use an approved setup token or enter an existing OAuth client from Airsoft Defence Authorised Apps. Use the exact callback URL shown in WordPress.

For hosted connections, reconnect on the environment's card to choose another approved store on that account. To use a different retailer account, revoke the previous registration on Airsoft Defence and reset the installation reference on that card. Checkout continues using its configured environment until you choose the other one.

## Compatibility targets

| Store configuration | Target |
| --- | --- |
| WordPress | 6.4 or later |
| PHP | 8.2 or later, with OpenSSL |
| Classic shortcode checkout | WooCommerce 7.9 or later |
| Checkout Block | WooCommerce 8.9 or later, with the Order information block present |
| Order storage | Classic order storage and HPOS through WooCommerce order APIs |

There is one plugin package. Classic and block checkout use different hooks and share the same option, order metadata, and SDK integration. If a store on WooCommerce 8.3–8.8 uses Checkout Block, use its classic checkout page until it upgrades. The configuration matrix is a staging acceptance target. [Additional Checkout Fields API](https://developer.woocommerce.com/docs/block-development/extensible-blocks/cart-and-checkout-blocks/additional-checkout-fields/) · [WooCommerce HPOS extension guide](https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/)

## Checkout setup and branding

Classic checkout uses WooCommerce’s existing `[woocommerce_checkout]` shortcode. On a Checkout Block page, keep the Order information inner block in the checkout layout. The plugin adds the optional member ID field automatically in either supported layout. No Airsoft Defence snippet is needed.

To add the camera button, open **WooCommerce → Airsoft Defence** and enable QR scanning under **Checkout**. The member ID field and its Airsoft Defence logo appear with or without the scanner. The official logo also appears on the connection settings and the Airsoft Defence order panel. The plugin serves both logo variants locally and selects a matching surface according to the browser’s light or dark preference.

## Check flow and order history

- Checkout captures the optional member ID in both checkout styles. QR scanning stays on the buyer’s device. It accepts Airsoft Defence member-profile QR URLs for the selected environment, keeps the player reference in the submitted field and shows **Member QR scanned** in its place. Use **Enter member ID instead** to clear the scan and return to manual entry. After Airsoft Defence resolves a scanned card, the order screen and staff recheck field show the readable member ID. The QR supplies a card reference at checkout. Camera access requires HTTPS and buyer permission. The decoder is bundled locally for browsers without native QR detection.
- When a buyer submits an order with a member ID, the plugin records the initial lookup during checkout. It stores a timestamped snapshot in WooCommerce order metadata, including for offline and pending payments. A slow API can add time to checkout. A concurrent order lock can defer the check to WP-Cron. A blank member ID skips the automatic lookup. Staff can supply it later.
- On the order, use **Save and check member ID** to enter a missing ID, correct it, or recheck the current one. Staff with WooCommerce management and permission to edit that order can check before or after payment. The panel preserves the checkout ID, initial automatic result and earlier staff checks. An older order without an environment needs an explicit Demo or Production choice on its first staff check.
- The integration uses the documented account details, exact member search, and defence status endpoints. It records the selected store and a local verification reference alongside each snapshot. The public API does not accept a store attribution parameter on the defence status endpoint or return an upstream lookup event ID for the order. The plugin does not claim those values as Airsoft Defence audit IDs.

No extra player profile fields, camera images, passwords, or OAuth credentials are saved in order metadata. OAuth secret material is encrypted in a separate non-autoloaded WordPress option for each environment using the WordPress authentication salt. Rotating that salt requires reconnecting.

## Troubleshoot a disconnected order

**Test connection** verifies the environment shown on its settings card. An order uses the environment recorded when it was placed. For example, if the order says Production and only Demo is connected, a staff check needs the Production connection. To test the Demo installation, make Demo active and place a fresh order with a Demo member ID. Existing orders keep their original routing.

Check payments typically create an On hold order. With a member ID provided, a fresh checkout exercises the automatic check while payment is still on hold. Orders already placed before the update can still be checked by staff.

## Staging checklist

Run both checkout types and both order storage modes before rollout. Configure both environments, switch after a Demo purchase, and confirm the earlier order rechecks on Demo. Use a guest order with an offline payment and an account order with an online sandbox payment. Confirm that repeated payment notifications keep the original snapshot. Check a valid reference, an unknown reference, a failed API call, and a manually rechecked order whose defence changes. Verify that a store the account cannot access is rejected and a revoked connection prompts staff to reconnect. Try QR on mobile and desktop, with permission denied, and with a site check-in QR. Move the Airsoft Defence box to the sidebar and confirm that the member field, action button and check history fit. Normal checkout checks run directly. The background queue is used for retrying a busy order or for eligible older orders when payment is recorded.

## Release notifications

The optional release feed is disabled by default. If you operate a release feed, set its public HTTPS URL in `wp-config.php` above the line that loads WordPress.

```php
define('ADWC_UPDATE_FEED_URL', 'https://updates.example.com/woocommerce/latest.json');
```

The endpoint should respond to an unauthenticated GET with HTTP 200 and a JSON object of up to 4 KiB. Use the latest published stable release as `version` in `MAJOR.MINOR.PATCH` format. The optional `security` field is a JSON boolean and defaults to `false`. Use `true` when the advertised release should be treated as an important security update by sites running an older version.

```json
{
  "version": "0.5.8",
  "security": true
}
```

The next admin visit schedules the first check, and WP-Cron runs subsequent checks daily. The request sends no retailer credentials, store details, or order information. It uses the same release feed regardless of the checkout environment. The release notice appears on the Airsoft Defence settings screen for users who can manage WooCommerce. Dismissal applies to the current user and site. A later release, or a dismissed release newly flagged as a security update, shows a fresh notice. Updates are installed manually using the release ZIP.

For a staging check, serve a sample response with a version above the installed one. Visit WordPress admin and let WP-Cron run, or run `wp cron event run adwc_check_release_feed` with WP-CLI after the event is scheduled. Dismiss the notice and reload, then change the version or set `security` to `true` on a previously dismissed normal release and run the event again.

## Build from source

The installable folder includes a namespace-isolated copy of the Airsoft Defence PHP Connector. It uses the connector to start and redeem the hosted connection, exchange the code, refresh tokens, and check orders. Existing manual connections also use it to register and read the account’s attached stores. The bundled PHP Connector uses the WordPress HTTP API. Preserve this transport when porting updates from the sibling SDK. To build the installable ZIP, run `pwsh -File tools/package.ps1` from the repository root. It packages the [plugin folder](airsoft-defence-for-woocommerce) and writes `airsoft-defence-for-woocommerce.zip` to the repository root.

The local checks use PHP and Node.js. See tests/ for the mocked checkout and SDK contract tests.

## Run the local tests

- Run `php tests/run.php` for the PHP tests. They exercise plugin startup, both checkout forms, the admin and OAuth flows, order checks, checkout queue behaviour, and the release checker. WordPress, WooCommerce and the remote service are represented by fixtures.
- Run `php tests/coverage.php --details` with Xdebug installed to measure executable PHP line coverage. The report includes the plugin entry point and first-party `src/` code. The SDK is measured in its own project. Browser and JavaScript code have separate tests.
- Run `node --test tests/scanner.test.cjs` for QR validation.
- On Windows with Chrome installed, run `./tests/browser-test.ps1` to exercise the cross-site OAuth return against the browser fixture.

These checks use synthetic credentials and data. Use the staging checklist above to verify real WordPress checkout, payment, storage and OAuth behaviour before rollout.

## Licence

The plugin is available under the [MIT License](LICENSE), copyright © 2026 Airsoft Defence Ltd.

- The bundled PHP connector includes its own [MIT licence notice](airsoft-defence-for-woocommerce/lib/connector/LICENSE).
- The QR reader bundles [zxing-wasm 1.2.11](https://www.npmjs.com/package/zxing-wasm/v/1.2.11). It includes the wrapper's [MIT notice](airsoft-defence-for-woocommerce/assets/zxing/LICENSE) and the underlying ZXing C++ [Apache 2.0 licence](airsoft-defence-for-woocommerce/assets/zxing/LICENSE-APACHE-2.0). The [upstream source and build instructions](https://github.com/Sec-ant/zxing-wasm) describe the reader build. See the WordPress readme for local changes to the assets.
