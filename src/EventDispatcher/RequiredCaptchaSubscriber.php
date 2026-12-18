<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\EventDispatcher;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\Attribute\RequiredCaptcha;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\InvalidCaptchaException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\MissingCaptchaException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Service\SiteServiceInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Uuid;

final class RequiredCaptchaSubscriber implements EventSubscriberInterface
{
    public const DEFAULT_HEADER_NAME = 'x-cf-turnstile-response';

    public function __construct(
        private readonly SiteServiceInterface $siteService,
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

        if ([] === ($event->getAttributes()[RequiredCaptcha::class] ?? [])) {
            return;
        }

        $request  = $event->getRequest();
        $response = $request->headers->get($this->headerName);

        if (empty($response)) {
            throw new MissingCaptchaException();
        }

        $idempotencyKey = Uuid::v5(Uuid::fromString(Uuid::NAMESPACE_DNS), hash('ripemd160', $response))->toRfc4122();

        try {
            $this->siteService->verify($response, $idempotencyKey, $request->getClientIp());
        } catch (\RuntimeException $e) {
            throw new InvalidCaptchaException($e);
        }
    }
}
