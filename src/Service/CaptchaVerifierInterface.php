<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Service;

interface CaptchaVerifierInterface
{
    /**
     * @throws \Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\CaptchaVerificationException
     */
    public function verify(string $response, ?string $remoteIp = null, ?string $action = null): void;
}
