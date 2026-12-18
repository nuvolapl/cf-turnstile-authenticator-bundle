<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Tests\EventDispatcher;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\EventDispatcher\TurnstileExceptionListener;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\InvalidCaptchaException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\MissingCaptchaException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class TurnstileExceptionListenerTest extends TestCase
{
    private HttpKernelInterface|MockObject $kernelMock;

    private TurnstileExceptionListener $listener;

    protected function setUp(): void
    {
        $this->kernelMock = $this->createMock(HttpKernelInterface::class);
        $this->listener   = new TurnstileExceptionListener();
    }

    public function testSubscribedEvents(): void
    {
        self::assertSame(
            ['kernel.exception' => ['onKernelException', -256]],
            TurnstileExceptionListener::getSubscribedEvents()
        );
    }

    public function testMissingCaptchaExceptionReturns400ProblemJson(): void
    {
        $event = $this->createEvent(new MissingCaptchaException());

        $this->listener->onKernelException($event);

        self::assertTrue($event->hasResponse());
        self::assertSame(Response::HTTP_BAD_REQUEST, $event->getResponse()->getStatusCode());
        self::assertSame('application/problem+json', $event->getResponse()->headers->get('Content-Type'));
        self::assertSame(
            [
                'type'   => 'about:blank',
                'title'  => 'Bad Request',
                'status' => 400,
                'detail' => 'Captcha response is required.',
            ],
            json_decode($event->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testInvalidCaptchaExceptionReturns403ProblemJson(): void
    {
        $event = $this->createEvent(new InvalidCaptchaException());

        $this->listener->onKernelException($event);

        self::assertTrue($event->hasResponse());
        self::assertSame(Response::HTTP_FORBIDDEN, $event->getResponse()->getStatusCode());
        self::assertSame('application/problem+json', $event->getResponse()->headers->get('Content-Type'));
        self::assertSame(
            [
                'type'   => 'about:blank',
                'title'  => 'Forbidden',
                'status' => 403,
                'detail' => 'Invalid captcha response.',
            ],
            json_decode($event->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    public function testUnrelatedExceptionIsIgnored(): void
    {
        $event = $this->createEvent(new \RuntimeException('Something else.'));

        $this->listener->onKernelException($event);

        self::assertFalse($event->hasResponse());
    }

    private function createEvent(\Throwable $throwable): ExceptionEvent
    {
        return new ExceptionEvent(
            $this->kernelMock,
            new Request(),
            HttpKernelInterface::MAIN_REQUEST,
            $throwable
        );
    }
}
