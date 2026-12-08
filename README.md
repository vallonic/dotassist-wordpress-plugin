# VERAssist for WordPress

WordPress plugin that puts the Assistant on a site and, for a signed-in WooCommerce customer, gives the Assistant a token this site signs that says who the customer is. Private for now.

To try it locally, use the demo repo `vallonic/dotassist-wordpress-demo` (WordPress + WooCommerce in Docker, with this folder mounted as the plugin).

## What it does

- **Widget.** Loads `{app}/widget/{property}/native.js` async on every front-end page, with `window.verassistConfig` set first, like the installation code in the dashboard (`App\Support\WidgetEmbed`). The owner pastes that code, or just the property ID, under Settings → VERAssist.
- **Signed-in customers.** With a key set, a page for a signed-in visitor gets `verassistConfig.identity = { url, nonce, platform }`. The widget calls `GET url` with the header `X-WP-Nonce: nonce`. The site's login cookie goes along because the call stays on the site's own domain. The answer is `{ token, expires_in }`.

The page itself holds nothing personal, only the route and a nonce. A caching plugin that wrongly caches a signed-in page therefore cannot hand one customer's token to the next.

## The token

A JWT, HS256, signed with the key from the settings. It is valid for 10 minutes.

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

The app checks the signature with the property's key, then `aud` against the property, `exp`, and `iss` against the property's domains. It looks orders up by `sub`. `email` is a hint only: WooCommerce lets a customer change it without confirming the new address.

Without a key or a property ID, the route answers 404 and pages get no `identity`.

## When the name changes

The name appears only in `includes/class-brand.php`, the header of `plugin.php` and `readme.txt` (and in the strings in `languages/`). The slug, text domain, options (`vallonic_assistant_*`), REST namespace (`vallonic-assistant/v1`), hooks and PHP namespace (`Vallonic\Assistant`) are neutral and stay the same, so sites keep their settings.

`Brand::CONFIG_GLOBAL` (`verassistConfig`) belongs to the widget. It changes only when the widget changes it.

## Development

- No dependencies and no build step. PHP 7.4+, WordPress 6.5+ (for the `.l10n.php` translations and async script loading).
- Dutch translations are in `languages/vallonic-assistant-nl_NL.l10n.php`. Copy follows the app's rules: always "de Assistent" / "the Assistant", never a pronoun after it.
- `bin/build-zip.sh` makes `build/vallonic-assistant.zip` from the last commit.
- Point the plugin at a local app with `define( 'VALLONIC_ASSISTANT_APP_URL', 'https://localhost' );` in `wp-config.php`. Only https is accepted.
