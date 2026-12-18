<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Attribute;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final class RequiredCaptcha
{
    public function __construct(
        public readonly ?string $action = null,
        public readonly ?bool $skipAuthenticated = null,
    ) {}
}
