<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Attribute;

/**
 * Requires a valid Cloudflare Turnstile response token on the request.
 *
 * Can be applied to a controller class (protecting all of its actions) or to
 * a single action method.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final class RequiredCaptcha
{
}
