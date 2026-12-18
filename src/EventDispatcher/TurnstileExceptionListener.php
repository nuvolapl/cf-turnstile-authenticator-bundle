<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\EventDispatcher;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\TurnstileException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class TurnstileExceptionListener implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            // Runs after the framework's ErrorListener (-128) so this JSON response wins.
            KernelEvents::EXCEPTION => ['onKernelException', -256],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $throwable = $event->getThrowable();

        if (!$throwable instanceof TurnstileException) {
            return;
        }

        $statusCode = $throwable->getStatusCode();

        $event->setResponse(
            new JsonResponse(
                [
                    'type'   => 'about:blank',
                    'title'  => Response::$statusTexts[$statusCode],
                    'status' => $statusCode,
                    'detail' => $throwable->getMessage(),
                    'code'   => $throwable->getErrorCode(),
                ],
                $statusCode,
                ['Content-Type' => 'application/problem+json'],
            )
        );
    }
}
