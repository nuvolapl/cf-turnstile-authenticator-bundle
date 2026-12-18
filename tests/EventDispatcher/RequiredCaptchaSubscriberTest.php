<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Tests\EventDispatcher;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\Attribute\RequiredCaptcha;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\EventDispatcher\RequiredCaptchaSubscriber;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Service\SiteServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class RequiredCaptchaSubscriberTest extends TestCase
{
    private SiteServiceInterface|MockObject $siteServiceMock;

    private HttpKernelInterface|MockObject $kernelMock;

    private RequiredCaptchaSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->siteServiceMock = $this->createMock(SiteServiceInterface::class);
        $this->kernelMock      = $this->createMock(HttpKernelInterface::class);
        $this->subscriber      = new RequiredCaptchaSubscriber($this->siteServiceMock);
    }

    public function testSubscribedEvents(): void
    {
        self::assertSame(
            ['kernel.request' => 'onKernelRequest'],
            RequiredCaptchaSubscriber::getSubscribedEvents()
        );
    }

    public function testUnprotectedControllerDoesNothing(): void
    {
        $event = $this->createEvent([UnprotectedController::class, 'index']);

        $this->siteServiceMock->expects(self::never())->method('verify');

        $this->subscriber->onKernelRequest($event);

        self::assertFalse($event->hasResponse());
    }

    public function testUnprotectedMethodDoesNothing(): void
    {
        $event = $this->createEvent([MethodProtectedController::class, 'openAction']);

        $this->siteServiceMock->expects(self::never())->method('verify');

        $this->subscriber->onKernelRequest($event);

        self::assertFalse($event->hasResponse());
    }

    public function testMethodAttributeWithoutHeaderReturns400(): void
    {
        $event = $this->createEvent([MethodProtectedController::class, 'protectedAction']);

        $this->siteServiceMock->expects(self::never())->method('verify');

        $this->subscriber->onKernelRequest($event);

        self::assertJsonResponse($event, Response::HTTP_BAD_REQUEST, 'Captcha response is required.');
    }

    public function testClassAttributeWithoutHeaderReturns400(): void
    {
        $event = $this->createEvent([ClassProtectedController::class, 'anyAction']);

        $this->siteServiceMock->expects(self::never())->method('verify');

        $this->subscriber->onKernelRequest($event);

        self::assertJsonResponse($event, Response::HTTP_BAD_REQUEST, 'Captcha response is required.');
    }

    public function testStringControllerAttributeWithoutHeaderReturns400(): void
    {
        $event = $this->createEvent(MethodProtectedController::class.'::protectedAction');

        $this->siteServiceMock->expects(self::never())->method('verify');

        $this->subscriber->onKernelRequest($event);

        self::assertJsonResponse($event, Response::HTTP_BAD_REQUEST, 'Captcha response is required.');
    }

    public function testInvalidCaptchaReturns403(): void
    {
        $request = $this->createRequest([MethodProtectedController::class, 'protectedAction']);
        $request->headers->set('x-cf-turnstile-response', 'invalid-token');

        $this->siteServiceMock
            ->expects(self::once())
            ->method('verify')
            ->with('invalid-token', self::anything(), self::anything())
            ->willThrowException(new \RuntimeException('Invalid token.'))
        ;

        $event = $this->createEventFromRequest($request);

        $this->subscriber->onKernelRequest($event);

        self::assertJsonResponse($event, Response::HTTP_FORBIDDEN, 'Invalid captcha response.');
    }

    public function testValidCaptchaDoesNothing(): void
    {
        $request = $this->createRequest([MethodProtectedController::class, 'protectedAction']);
        $request->headers->set('x-cf-turnstile-response', 'valid-token');

        $this->siteServiceMock
            ->expects(self::once())
            ->method('verify')
            ->with('valid-token', self::anything(), self::anything())
            ->willReturn(true)
        ;

        $event = $this->createEventFromRequest($request);

        $this->subscriber->onKernelRequest($event);

        self::assertFalse($event->hasResponse());
    }

    private function createEvent(array|string $controller): RequestEvent
    {
        return $this->createEventFromRequest($this->createRequest($controller));
    }

    private function createEventFromRequest(Request $request): RequestEvent
    {
        return new RequestEvent($this->kernelMock, $request, HttpKernelInterface::MAIN_REQUEST);
    }

    private function createRequest(array|string $controller): Request
    {
        $request = new Request();
        $request->attributes->set('_controller', $controller);

        return $request;
    }

    private static function assertJsonResponse(RequestEvent $event, int $statusCode, string $message): void
    {
        self::assertTrue($event->hasResponse());
        self::assertSame($statusCode, $event->getResponse()->getStatusCode());
        self::assertSame(
            ['error' => $message],
            json_decode($event->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)
        );
    }
}

final class UnprotectedController
{
    public function index(): void {}
}

final class MethodProtectedController
{
    #[RequiredCaptcha]
    public function protectedAction(): void {}

    public function openAction(): void {}
}

#[RequiredCaptcha]
final class ClassProtectedController
{
    public function anyAction(): void {}
}
