<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Tests\EventDispatcher;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\Attribute\RequiredCaptcha;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\EventDispatcher\RequiredCaptchaSubscriber;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\CaptchaVerificationException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\InvalidCaptchaException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Exception\MissingCaptchaException;
use Nuvola\CloudflareTurnstileAuthenticatorBundle\Service\CaptchaVerifierInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class RequiredCaptchaSubscriberTest extends TestCase
{
    private CaptchaVerifierInterface|MockObject $verifierMock;

    private RequiredCaptchaSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->verifierMock = $this->createMock(CaptchaVerifierInterface::class);
        $this->subscriber   = new RequiredCaptchaSubscriber($this->verifierMock, 'x-cf-turnstile-response');
    }

    public function testSubscribedEvents(): void
    {
        self::assertSame(
            ['kernel.controller' => ['onKernelController', 20]],
            RequiredCaptchaSubscriber::getSubscribedEvents()
        );
    }

    #[DataProvider('protectedControllers')]
    public function testWithoutHeaderThrowsMissing(string|array $controller): void
    {
        $this->verifierMock->expects(self::never())->method('verify');
        $this->expectException(MissingCaptchaException::class);

        $this->subscriber->onKernelController($this->event($controller));
    }

    public static function protectedControllers(): iterable
    {
        yield 'method attribute' => [[MethodProtectedController::class, 'protectedAction']];
        yield 'class attribute' => [[ClassProtectedController::class, 'anyAction']];
        yield 'string controller' => [MethodProtectedController::class.'::protectedAction'];
    }

    public function testUnprotectedMethodDoesNothing(): void
    {
        $this->verifierMock->expects(self::never())->method('verify');

        $this->subscriber->onKernelController($this->event([MethodProtectedController::class, 'openAction']));
    }

    public function testInvalidCaptchaThrowsInvalid(): void
    {
        $this->verifierMock
            ->expects(self::once())
            ->method('verify')
            ->willThrowException(new CaptchaVerificationException('Invalid token.'))
        ;
        $this->expectException(InvalidCaptchaException::class);

        $this->subscriber->onKernelController($this->event([MethodProtectedController::class, 'protectedAction'], 'invalid-token'));
    }

    public function testValidCaptchaDoesNothing(): void
    {
        $this->verifierMock
            ->expects(self::once())
            ->method('verify')
            ->with('valid-token', self::anything(), self::anything())
        ;

        $this->subscriber->onKernelController($this->event([MethodProtectedController::class, 'protectedAction'], 'valid-token'));
    }

    public function testActionIsPassedToVerifier(): void
    {
        $this->verifierMock
            ->expects(self::once())
            ->method('verify')
            ->with('valid-token', self::anything(), 'draft')
        ;

        $this->subscriber->onKernelController($this->event([ActionProtectedController::class, 'draftAction'], 'valid-token'));
    }

    public function testCustomHeaderNameIsUsed(): void
    {
        $subscriber = new RequiredCaptchaSubscriber($this->verifierMock, 'x-custom-header');

        $this->verifierMock->expects(self::once())->method('verify');

        $subscriber->onKernelController($this->event([MethodProtectedController::class, 'protectedAction'], 'valid-token', 'x-custom-header'));
    }

    public function testCustomHeaderNameMissingThrowsMissing(): void
    {
        $subscriber = new RequiredCaptchaSubscriber($this->verifierMock, 'x-custom-header');

        $this->verifierMock->expects(self::never())->method('verify');
        $this->expectException(MissingCaptchaException::class);

        $subscriber->onKernelController($this->event([MethodProtectedController::class, 'protectedAction'], 'valid-token'));
    }

    public function testDisabledSkipsVerification(): void
    {
        $subscriber = new RequiredCaptchaSubscriber($this->verifierMock, 'x-cf-turnstile-response', false, null, false);

        $this->verifierMock->expects(self::never())->method('verify');

        $subscriber->onKernelController($this->event([MethodProtectedController::class, 'protectedAction']));
    }

    #[DataProvider('skipAuthenticatedCases')]
    public function testSkipAuthenticated(bool $configSkip, string $method, bool $loggedIn, bool $expectSkip): void
    {
        $tokenStorage = new TokenStorage();

        if ($loggedIn) {
            $tokenStorage->setToken(new UsernamePasswordToken(new InMemoryUser('user', null), 'main'));
        }

        $subscriber = new RequiredCaptchaSubscriber($this->verifierMock, 'x-cf-turnstile-response', $configSkip, $tokenStorage);

        $this->verifierMock->expects(self::never())->method('verify');

        if (!$expectSkip) {
            $this->expectException(MissingCaptchaException::class);
        }

        $subscriber->onKernelController($this->event([SkipAuthenticatedController::class, $method]));
    }

    public static function skipAuthenticatedCases(): iterable
    {
        yield 'config on, logged in' => [true, 'defaultAction', true, true];
        yield 'config on, anonymous' => [true, 'defaultAction', false, false];
        yield 'config off, logged in' => [false, 'defaultAction', true, false];
        yield 'attribute on, logged in' => [false, 'skipAction', true, true];
        yield 'attribute off overrides config' => [true, 'noSkipAction', true, false];
    }

    private function event(string|array $controller, ?string $header = null, string $headerName = 'x-cf-turnstile-response'): ControllerEvent
    {
        $request = new Request();

        if (null !== $header) {
            $request->headers->set($headerName, $header);
        }

        return new ControllerEvent(
            $this->createMock(HttpKernelInterface::class),
            $controller,
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        );
    }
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

final class SkipAuthenticatedController
{
    #[RequiredCaptcha]
    public static function defaultAction(): void {}

    #[RequiredCaptcha(skipAuthenticated: true)]
    public static function skipAction(): void {}

    #[RequiredCaptcha(skipAuthenticated: false)]
    public static function noSkipAction(): void {}
}

final class ActionProtectedController
{
    #[RequiredCaptcha(action: 'draft')]
    public static function draftAction(): void {}
}
