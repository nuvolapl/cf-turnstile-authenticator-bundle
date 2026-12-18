<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception;

use Symfony\Component\HttpKernel\Exception\HttpException;

abstract class TurnstileException extends HttpException
{
    abstract public function getErrorCode(): string;
}
