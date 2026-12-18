<?php

declare(strict_types=1);

namespace Nuvola\CloudflareTurnstileAuthenticatorBundle\Tests\Attribute;

use Nuvola\CloudflareTurnstileAuthenticatorBundle\Attribute\RequiredCaptcha;
use PHPUnit\Framework\TestCase;

class RequiredCaptchaTest extends TestCase
{
    public function testTargetsClassAndMethod(): void
    {
        $reflection = new \ReflectionClass(RequiredCaptcha::class);
        $attributes = $reflection->getAttributes(\Attribute::class);

        self::assertNotEmpty($attributes);

        $attribute = $attributes[0]->newInstance();

        self::assertSame(
            \Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD,
            $attribute->flags
        );
    }

    public function testActionDefaultsToNull(): void
    {
        self::assertNull((new RequiredCaptcha())->action);
    }

    public function testActionIsConfigurable(): void
    {
        self::assertSame('draft', (new RequiredCaptcha(action: 'draft'))->action);
    }
}
