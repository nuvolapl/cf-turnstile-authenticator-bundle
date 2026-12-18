<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception;

use Symfony\Component\HttpFoundation\Response;

final class MissingCaptchaException extends TurnstileException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(Response::HTTP_BAD_REQUEST, 'Captcha response is required.', $previous);
    }

    public function getErrorCode(): string
    {
        return 'captcha_required';
    }
}
