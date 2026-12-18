<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Tests\EventDispatcher;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\EventDispatcher\TurnstileExceptionListener;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\InvalidCaptchaException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\MissingCaptchaException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\TurnstileException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class TurnstileExceptionListenerTest extends TestCase
{
    private TurnstileExceptionListener $listener;

    protected function setUp(): void
    {
        $this->listener = new TurnstileExceptionListener();
    }

    public function testSubscribedEvents(): void
    {
        self::assertSame(
            ['kernel.exception' => ['onKernelException', -256]],
            TurnstileExceptionListener::getSubscribedEvents()
        );
    }

    #[DataProvider('turnstileExceptions')]
    public function testReturnsProblemJson(TurnstileException $exception, int $status, string $title, string $detail, string $code): void
    {
        $event = $this->event($exception);

        $this->listener->onKernelException($event);

        $response = $event->getResponse();
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame(
            ['type' => 'about:blank', 'title' => $title, 'status' => $status, 'detail' => $detail, 'code' => $code],
            json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR),
        );
    }

    public static function turnstileExceptions(): iterable
    {
        yield 'missing' => [new MissingCaptchaException(), Response::HTTP_BAD_REQUEST, 'Bad Request', 'Captcha response is required.', 'captcha_required'];
        yield 'invalid' => [new InvalidCaptchaException(), Response::HTTP_FORBIDDEN, 'Forbidden', 'Invalid captcha response.', 'captcha_invalid'];
    }

    public function testUnrelatedExceptionIsIgnored(): void
    {
        $event = $this->event(new \RuntimeException());

        $this->listener->onKernelException($event);

        self::assertFalse($event->hasResponse());
    }

    private function event(\Throwable $throwable): ExceptionEvent
    {
        return new ExceptionEvent(
            $this->createMock(HttpKernelInterface::class),
            new Request(),
            HttpKernelInterface::MAIN_REQUEST,
            $throwable,
        );
    }
}
