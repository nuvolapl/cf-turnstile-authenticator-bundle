<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception;

use Symfony\Component\HttpFoundation\Response;

final class InvalidCaptchaException extends TurnstileException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(Response::HTTP_FORBIDDEN, 'Invalid captcha response.', $previous);
    }

    public function getErrorCode(): string
    {
        return 'captcha_invalid';
    }
}
