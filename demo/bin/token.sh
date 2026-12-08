#!/usr/bin/env bash
# Prints a token for the demo customer, and its claims checked against the key: what the
# widget gets from the identity route. Usage: bin/token.sh [login]
set -euo pipefail
cd "$(dirname "$0")/.."
LOGIN="${1:-klant}"
bin/wp eval "
\$user  = get_user_by( 'login', '$LOGIN' );
if ( ! \$user ) { fwrite( STDERR, 'No user $LOGIN' . PHP_EOL ); exit( 1 ); }
\$token = Vallonic\\Assistant\\Identity::token_for( \$user, time() );
echo \$token, PHP_EOL, PHP_EOL;
\$claims = Vallonic\\Assistant\\Settings::connection() !== null
    ? Vallonic\\Assistant\\Jwt::decode_eddsa( \$token, sodium_crypto_sign_publickey_from_secretkey( Vallonic\\Assistant\\Settings::signing_key() ), time() )
    : Vallonic\\Assistant\\Jwt::decode( \$token, Vallonic\\Assistant\\Settings::secret(), time() );
echo wp_json_encode( \$claims, JSON_PRETTY_PRINT ), PHP_EOL;
"
