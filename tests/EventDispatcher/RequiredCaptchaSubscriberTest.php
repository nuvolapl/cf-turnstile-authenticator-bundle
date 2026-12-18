<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Tests\EventDispatcher;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\Attribute\RequiredCaptcha;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\EventDispatcher\RequiredCaptchaSubscriber;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\InvalidCaptchaException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\MissingCaptchaException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Service\SiteServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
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
        $this->subscriber      = new RequiredCaptchaSubscriber($this->siteServiceMock, 'x-cf-turnstile-response');
    }

    public function testSubscribedEvents(): void
    {
        self::assertSame(
            ['kernel.controller' => ['onKernelController', 20]],
            RequiredCaptchaSubscriber::getSubscribedEvents()
        );
    }

    public function testUnprotectedControllerDoesNothing(): void
    {
        $event = $this->createEvent([UnprotectedController::class, 'index']);

        $this->siteServiceMock->expects(self::never())->method('verify');

        $this->subscriber->onKernelController($event);
    }

    public function testUnprotectedMethodDoesNothing(): void
    {
        $event = $this->createEvent([MethodProtectedController::class, 'openAction']);

        $this->siteServiceMock->expects(self::never())->method('verify');

        $this->subscriber->onKernelController($event);
    }

    public function testMethodAttributeWithoutHeaderThrowsMissing(): void
    {
        $event = $this->createEvent([MethodProtectedController::class, 'protectedAction']);

        $this->siteServiceMock->expects(self::never())->method('verify');

        $this->assertThrows(
            MissingCaptchaException::class,
            Response::HTTP_BAD_REQUEST,
            'Captcha response is required.',
            fn () => $this->subscriber->onKernelController($event)
        );
    }

    public function testClassAttributeWithoutHeaderThrowsMissing(): void
    {
        $event = $this->createEvent([ClassProtectedController::class, 'anyAction']);

        $this->siteServiceMock->expects(self::never())->method('verify');

        $this->assertThrows(
            MissingCaptchaException::class,
            Response::HTTP_BAD_REQUEST,
            'Captcha response is required.',
            fn () => $this->subscriber->onKernelController($event)
        );
    }

    public function testStringControllerAttributeWithoutHeaderThrowsMissing(): void
    {
        $event = $this->createEvent(MethodProtectedController::class.'::protectedAction');

        $this->siteServiceMock->expects(self::never())->method('verify');

        $this->assertThrows(
            MissingCaptchaException::class,
            Response::HTTP_BAD_REQUEST,
            'Captcha response is required.',
            fn () => $this->subscriber->onKernelController($event)
        );
    }

    public function testInvalidCaptchaThrowsInvalid(): void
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

        $this->assertThrows(
            InvalidCaptchaException::class,
            Response::HTTP_FORBIDDEN,
            'Invalid captcha response.',
            fn () => $this->subscriber->onKernelController($event)
        );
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

        $this->subscriber->onKernelController($event);
    }

    public function testCustomHeaderNameIsUsed(): void
    {
        $subscriber = new RequiredCaptchaSubscriber($this->siteServiceMock, 'x-custom-header');

        $request = $this->createRequest([MethodProtectedController::class, 'protectedAction']);
        $request->headers->set('x-custom-header', 'valid-token');

        $this->siteServiceMock
            ->expects(self::once())
            ->method('verify')
            ->with('valid-token', self::anything(), self::anything())
            ->willReturn(true)
        ;

        $subscriber->onKernelController($this->createEventFromRequest($request));
    }

    public function testCustomHeaderNameMissingThrowsMissing(): void
    {
        $subscriber = new RequiredCaptchaSubscriber($this->siteServiceMock, 'x-custom-header');

        $request = $this->createRequest([MethodProtectedController::class, 'protectedAction']);
        $request->headers->set('x-cf-turnstile-response', 'valid-token');

        $this->siteServiceMock->expects(self::never())->method('verify');

        $this->assertThrows(
            MissingCaptchaException::class,
            Response::HTTP_BAD_REQUEST,
            'Captcha response is required.',
            fn () => $subscriber->onKernelController($this->createEventFromRequest($request))
        );
    }

    private function assertThrows(string $exceptionClass, int $statusCode, string $message, callable $callback): void
    {
        try {
            $callback();
            self::fail(sprintf('Expected exception "%s" to be thrown.', $exceptionClass));
        } catch (\Throwable $e) {
            self::assertInstanceOf($exceptionClass, $e);
            self::assertSame($statusCode, $e->getStatusCode());
            self::assertSame($message, $e->getMessage());
        }
    }

    private function createEvent(array|string $controller): ControllerEvent
    {
        return $this->createEventFromRequest($this->createRequest($controller));
    }

    private function createEventFromRequest(Request $request): ControllerEvent
    {
        return new ControllerEvent(
            $this->kernelMock,
            $request->attributes->get('_controller'),
            $request,
            HttpKernelInterface::MAIN_REQUEST
        );
    }

    private function createRequest(array|string $controller): Request
    {
        $request = new Request();
        $request->attributes->set('_controller', $controller);

        return $request;
    }
}

final class UnprotectedController
{
    public static function index(): void {}
}

final class MethodProtectedController
{
    #[RequiredCaptcha]
    public static function protectedAction(): void {}

    public static function openAction(): void {}
}

#[RequiredCaptcha]
final class ClassProtectedController
{
    public static function anyAction(): void {}
}
