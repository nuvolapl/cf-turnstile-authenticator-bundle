# Nuvola Cloudflare Turnstile Authenticator Bundle
[![.github/workflows/main.yaml](https://github.com/nuvolapl/cf-turnstile-authenticator-bundle/actions/workflows/main.yaml/badge.svg)](https://github.com/nuvolapl/cf-turnstile-authenticator-bundle/actions/workflows/main.yaml)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)

This bundle verifies the response from [Cloudflare Turnstile](https://www.cloudflare.com/products/turnstile/) and protects routes that require a valid captcha.

## Configuration

### To install the bundle, follow these steps:

- The following parameters are required for bundle configuration in the `./config/packages/cf_turnstile_authenticator.yaml` file:

```yaml
cf_turnstile_authenticator:
    secret_key: '%env(string:CF_TURNSTILE_AUTHENTICATOR_SECRET_KEY)%'
    enabled: '%env(bool:TURNSTILE_ENABLED)%' # optional, set to false to turn the protection off, default true
    header_name: x-cf-turnstile-response # optional, this is the default
    hostname: api.nuvola.pl              # optional, expected hostname for strict mode
    strict: '%env(bool:TURNSTILE_STRICT)%' # optional, verify action + hostname, default false
    skip_authenticated: true               # optional, skip captcha for logged-in users, default false
    http_client: http_client               # optional, HTTP client service id (e.g. to swap for MockHttpClient in tests)
```

`skip_authenticated` can be overridden per endpoint: `#[RequiredCaptcha(skipAuthenticated: true)]`.

- add the `CF_TURNSTILE_AUTHENTICATOR_SECRET_KEY` environment variable to the `.env` file with a [dummy secret key](https://developers.cloudflare.com/turnstile/reference/testing/#dummy-sitekeys-and-secret-keys/)
- add the `CF_TURNSTILE_AUTHENTICATOR_SECRET_KEY` environment variable to the `.env.local` file with the secret key from [Cloudflare Turnstile](https://www.cloudflare.com/products/turnstile/)

## Installation

### To install the bundle, follow these steps:

- Run the following command to install the bundle:

```shell
composer require nuvolapl/cf-turnstile-authenticator-bundle
```
- add the bundle to the `./config/bundles.php` file:

```php
<?php
// ...
    Nuvola\CloudflareTurnstileAuthenticatorBundle\CloudflareTurnstileAuthenticatorBundle::class => ['all' => true],
// ...
```

## Usage

Add the `#[RequiredCaptcha]` attribute to a controller class (to protect all of its actions) or to a single action:

```php
<?php

namespace App\Controller;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\Attribute\RequiredCaptcha;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

final class PublicController extends AbstractController
{
    #[RequiredCaptcha(action: 'draft')]
    public function users(): Response
    {
        // ...
    }
}
```

The optional `action` is the [Turnstile action](https://developers.cloudflare.com/turnstile/get-started/client-side-rendering/) expected for this endpoint (`draft`, `publish`, `search`, ...).

The bundle registers a controller listener that verifies the `x-cf-turnstile-response` header on every matched controller carrying the attribute:

- missing or empty header -> `400 Bad Request`
- invalid token -> `403 Forbidden` (`code: captcha_invalid`)

Errors are returned as `application/problem+json` (RFC 7807):

```json
{
  "type": "about:blank",
  "title": "Bad Request",
  "status": 400,
  "detail": "Captcha response is required.",
  "code": "captcha_required"
}
```

### Strict mode

When `strict: true` is set, the bundle additionally verifies the `action` and `hostname` returned by Cloudflare against the expected values (`#[RequiredCaptcha(action: ...)]` and the configured `hostname`). A mismatch is rejected with `403 Forbidden`.

Verification fails closed: a network error or timeout (3 s connection / 5 s total) is treated as an invalid captcha and returns `403`, never a pass-through or a `500`.

```shell
curl -H "x-cf-turnstile-response: $RESPONSE" https://api.nuvola.pl/api/public/users/7ff847d9-a2e0-4f93-9c00-b59ecd51a766
```

- `$RESPONSE` is a variable that stores [the token retrieved](https://developers.cloudflare.com/turnstile/get-started/client-side-rendering/) in the web browser

## Deprecated: security authenticator

The `CloudflareTurnstileAuthenticator` security authenticator is deprecated. Use the `#[RequiredCaptcha]` attribute instead.

To use the deprecated authenticator, add the following code to the `./config/packages/security.yaml` file:

```yaml
security:
# ...
    firewalls:
# ...
        # adjust the name and pattern to your application!
        public:
            pattern: ^/api/public/
            stateless: true
            custom_authenticators:
              - Nuvola\CloudflareTurnstileAuthenticatorBundle\Security\CloudflareTurnstileAuthenticator
# ...
    access_control:
      - { path: ^/api/public/, roles: IS_AUTHENTICATED_FULLY }
# ...
```

After adding this configuration, only requests authenticated by a [response token](https://developers.cloudflare.com/turnstile/get-started/client-side-rendering/) from [Cloudflare Turnstile](https://developers.cloudflare.com/turnstile/get-started/server-side-validation/) will be passed.
