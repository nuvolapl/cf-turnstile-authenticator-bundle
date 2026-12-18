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
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class RequiredCaptchaSubscriber implements EventSubscriberInterface
{
    public const DEFAULT_HEADER_NAME = 'x-cf-turnstile-response';

    public function __construct(
        private readonly CaptchaVerifierInterface $verifier,
        private readonly string $headerName,
        private readonly bool $skipAuthenticated = false,
        private readonly ?TokenStorageInterface $tokenStorage = null,
        private readonly bool $enabled = true,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => ['onKernelController', 20],
        ];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        if (!$this->enabled || !$event->isMainRequest()) {
            return;
        }

        $attributes = $event->getAttributes()[RequiredCaptcha::class] ?? [];

        if ([] === $attributes) {
            return;
        }

        $attribute = $attributes[array_key_last($attributes)];

        if (($attribute->skipAuthenticated ?? $this->skipAuthenticated) && null !== $this->tokenStorage?->getToken()?->getUser()) {
            return;
        }

        $request  = $event->getRequest();
        $response = $request->headers->get($this->headerName);

        if (empty($response)) {
            throw new MissingCaptchaException();
        }

        try {
            $this->verifier->verify($response, $request->getClientIp(), $attribute->action);
        } catch (CaptchaVerificationException $e) {
            throw new InvalidCaptchaException($e);
        }
    }
}
