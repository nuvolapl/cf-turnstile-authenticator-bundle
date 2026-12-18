<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\EventDispatcher;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\Attribute\RequiredCaptcha;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\CaptchaVerificationException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\InvalidCaptchaException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\MissingCaptchaException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Service\CaptchaVerifierInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class RequiredCaptchaSubscriber implements EventSubscriberInterface
{
    public const DEFAULT_HEADER_NAME = 'x-cf-turnstile-response';

    public function __construct(
        private readonly CaptchaVerifierInterface $verifier,
        private readonly string $headerName,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => ['onKernelController', 20],
        ];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $attributes = $event->getAttributes()[RequiredCaptcha::class] ?? [];

        if ([] === $attributes) {
            return;
        }

        $action   = $attributes[array_key_last($attributes)]->action;
        $request  = $event->getRequest();
        $response = $request->headers->get($this->headerName);

        if (empty($response)) {
            throw new MissingCaptchaException();
        }

        try {
            $this->verifier->verify($response, $request->getClientIp(), $action);
        } catch (CaptchaVerificationException $e) {
            throw new InvalidCaptchaException($e);
        }
    }
}
