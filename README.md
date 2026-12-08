# VERAssist for WordPress

WordPress plugin that puts the Assistant on a site, gives the Assistant a token this site signs that says who a signed-in customer is, and with WooCommerce answers the Assistant's questions about one order.

The plugin holds no secret of ours: what it does rests on a key pair this site makes itself at Connect (see below), so the code can be read by anyone. Found a security problem? Report it privately under Security → Report a vulnerability, not in an issue.

To try it locally: `demo/` holds WordPress + WooCommerce in Docker with this repo mounted as the plugin (see Development). A site built by hand can sign the same token with the key on the dashboard page Recognise signed-in customers: see [`vallonic/dotassist-identity-demo`](https://github.com/vallonic/dotassist-identity-demo).

## What it does

- **Widget.** Loads `{app}/widget/{property}/native.js` async on every front-end page, with `window.verassistConfig` set first, like the installation code in the dashboard.
- **Connect.** Settings → VERAssist → Connect sends the admin to `{app}/app/connect-wordpress?site&return&state`. There they pick a property: only one they manage members of, with one of its domains equal to the site's host. They come back with a one-time code (5 minutes). This server makes an Ed25519 key pair and trades the code at `POST {api}/api/wordpress/connect/exchange` (`code`, `site`, `public_key`, `platform`) for `{ property_id, site_id, app_public_key }`. Nothing secret travels: the site keeps its secret key (option `vallonic_assistant_signing_key`, never autoloaded), the app keeps its own. The state is per admin and used once. Connecting again makes new keys on both sides. Pasting the installation code (or only the ID) still works.
- **Orders.** `POST {site}/?rest_route=/vallonic-assistant/v1/orders` (`includes/class-orders.php`) answers the app about one order, instead of WooCommerce's REST API, whose read key reads every order with every customer's details. See [Orders](#orders).
- **Signed-in customers.** With a key set, a page for a signed-in visitor gets `verassistConfig.identity.getToken()`, the same function every site gives the widget. Here it calls `GET {url}` with the header `X-WP-Nonce: {nonce}` (both also in `verassistConfig.identity`). The site's login cookie goes along because the call stays on the site's own domain. The route answers `{ token, expires_in }`, and `getToken()` resolves to the token, or to `null`.

The page itself holds nothing personal, only the route and a nonce. A caching plugin that wrongly caches a signed-in page therefore cannot hand one customer's token to the next.

## The token

A JWT valid for 10 minutes. After Connect it is EdDSA (Ed25519), signed with this site's own key, with `kid` set to the `site_id` from Connect: the app checks it with the public key it got then and could not make one itself. With a key pasted from the dashboard instead (a site that cannot Connect), it is HS256 with that key.

| Claim | Value |
|---|---|
| `v` | `1`, the format of these claims |
| `iss` | `home_url('/')` of the site |
| `aud` | the property ID |
| `sub` | the WordPress user ID; WooCommerce uses it as the customer ID |
| `email` | the account's email address |
| `platform` | `woocommerce` or `wordpress` |
| `iat`, `exp` | issued at, expires (seconds) |
| `jti` | a UUID per token, so the app can refuse a token it has seen before |

The app checks the signature, then `aud` against the property, `exp`, and `iss` against the property's domains. It looks orders up by `sub`. `email` is a hint only: WooCommerce lets a customer change it without confirming the new address.

Without a key or a property ID, the route answers 404 and pages get no `identity`.

## Orders

Only after Connect, with WooCommerce active and the box under Settings → VERAssist → Orders on (the default).

The request body is `{ "request": "<JWT>" }`, EdDSA, signed with the app's key for this site and checked with `app_public_key` from Connect. Refused (403): another signature, `aud` not this site's host (lower case, without `www.`), `sub` not the property ID, valid for more than two minutes, issued in the future, a `jti` seen before. The site's database holds nothing that can sign one.

Two questions, in `lookup`:

| `lookup` | With | Answer |
|---|---|---|
| `order` | `number` and `postcode` or `email` | that order, if the postcode (billing or shipping, spaces and case aside) or the billing e-mail matches; the number goes through `woocommerce_shortcode_order_tracking_order_id`, as in WooCommerce's own tracking form |
| `customer` | `identity`, a token this site signed (above) | the customer's latest five orders; a token the app made lists nothing |

The answer is `{ "orders": [...] }`, empty when nothing matches: an unknown number and a wrong postcode look the same. Each order has `number`, `status` (WooCommerce's label), `created`, `completed`, `items` (`name`, `quantity`) and `tracking` (`carrier`, `code`, `url`, from WooCommerce Shipment Tracking or the `vallonic_assistant_order_tracking` filter). Never a name, address, e-mail address or phone number.

After 60 orders not found in an hour the route answers 429 for the rest of that hour, whoever asks: even with the app's key, order numbers cannot be guessed here. The app stops a conversation itself after five.

## When the name changes

The name appears only in `includes/class-brand.php`, the header of `plugin.php` and `readme.txt` (and in the strings in `languages/`). The slug, text domain, options (`vallonic_assistant_*`), REST namespace (`vallonic-assistant/v1`), hooks and PHP namespace (`Vallonic\Assistant`) are neutral and stay the same, so sites keep their settings.

`Brand::CONFIG_GLOBAL` (`verassistConfig`) belongs to the widget. It changes only when the widget changes it.

## Development

- No dependencies and no build step. PHP 7.4+, WordPress 6.5+ (for the `.l10n.php` translations and async script loading).
- Dutch translations are in `languages/vallonic-assistant-nl_NL.l10n.php`. Copy follows the app's rules: always "de Assistent" / "the Assistant", never a pronoun after it.
- `bin/build-zip.sh` makes `build/vallonic-assistant.zip` from the last commit.
- `demo/`: `demo/bin/setup.sh` starts WordPress (Dutch) + WooCommerce on http://localhost:8088 with this repo as the plugin, three products and a customer (`admin`/`admin`, `klant`/`klant`). Set `PROPERTY_ID` in `demo/.env` and run it again. `demo/bin/token.sh` prints a token for the customer, `demo/bin/wp` runs WP-CLI. `docker compose -f demo/docker-compose.yml down -v` removes it. Not in the zip.
- Connect against a local dotassist: in `demo/.env` uncomment `COMPOSE_FILE` and `ASSISTANT_API_URL`. WordPress then joins the `dotassist_sail` network and trades the code at `http://laravel.test`, while the browser uses `https://localhost`. Locally the app offers any property you manage to a site on `localhost`.
- Point the plugin at a local app with `define( 'VALLONIC_ASSISTANT_APP_URL', 'https://localhost' );` in `wp-config.php`. Only https is accepted. `VALLONIC_ASSISTANT_API_URL` sets where this server calls the app (Connect) and may be http.
