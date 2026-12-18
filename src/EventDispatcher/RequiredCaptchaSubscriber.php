<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\EventDispatcher;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\Attribute\RequiredCaptcha;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Service\SiteServiceInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Uuid;

final class RequiredCaptchaSubscriber implements EventSubscriberInterface
{
    private const HEADER_NAME = 'x-cf-turnstile-response';

    public function __construct(
        private readonly SiteServiceInterface $siteService,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => 'onKernelRequest',
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        if (!$this->isCaptchaRequired($event->getRequest())) {
            return;
        }

        $request  = $event->getRequest();
        $response = $request->headers->get(self::HEADER_NAME);

        if (null === $response || '' === $response) {
            $event->setResponse(
                new JsonResponse(['error' => 'Captcha response is required.'], Response::HTTP_BAD_REQUEST)
            );

            return;
        }

        $idempotencyKey = Uuid::v5(Uuid::fromString(Uuid::NAMESPACE_DNS), hash('ripemd160', $response))->toRfc4122();

        try {
            $this->siteService->verify($response, $idempotencyKey, $request->getClientIp());
        } catch (\RuntimeException) {
            $event->setResponse(
                new JsonResponse(['error' => 'Invalid captcha response.'], Response::HTTP_FORBIDDEN)
            );
        }
    }

    private function isCaptchaRequired(Request $request): bool
    {
        $controller = $request->attributes->get('_controller');

        if (!\is_string($controller) && !\is_array($controller) && !\is_object($controller)) {
            return false;
        }

        [$class, $method] = $this->reflectController($controller);

        if (null === $class) {
            return false;
        }

        if (null !== $method && [] !== $method->getAttributes(RequiredCaptcha::class)) {
            return true;
        }

        return [] !== $class->getAttributes(RequiredCaptcha::class);
    }

    /**
     * @return array{0: \ReflectionClass, 1: ?\ReflectionMethod}|null
     */
    private function reflectController(string|array|object $controller): ?array
    {
        $class  = null;
        $method = null;

        if (\is_string($controller)) {
            if (str_contains($controller, '::')) {
                [$class, $method] = explode('::', $controller, 2);
            } else {
                $class  = $controller;
                $method = '__invoke';
            }
        } elseif (\is_array($controller) && isset($controller[0], $controller[1]) && \is_string($controller[1])) {
            $class  = \is_object($controller[0]) ? $controller[0]::class : $controller[0];
            $method = $controller[1];
        } elseif (\is_object($controller)) {
            $class  = $controller::class;
            $method = '__invoke';
        }

        if (!\is_string($class) || !class_exists($class)) {
            return null;
        }

        try {
            $classReflection = new \ReflectionClass($class);

            $methodReflection = null === $method
                ? null
                : $classReflection->getMethod($method);

            return [$classReflection, $methodReflection];
        } catch (\ReflectionException) {
            return null;
        }
    }
}
