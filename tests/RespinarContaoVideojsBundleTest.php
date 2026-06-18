<?php

declare(strict_types=1);

/*
 * This file is part of Contao Video.js Bundle.
 *
 * (c) Hamid Peywasti 2024 <hamid@respinar.com>
 *
 * @license MIT
 */

namespace Respinar\ContaoVideojsBundle\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Respinar\ContaoVideojsBundle\Controller\ContentElement\VideojsController;
use Respinar\ContaoVideojsBundle\RespinarContaoVideojsBundle;

class RespinarContaoVideojsBundleTest extends TestCase
{
    public function testCanBeInstantiated(): void
    {
        $bundle = new RespinarContaoVideojsBundle();

        $this->assertInstanceOf(RespinarContaoVideojsBundle::class, $bundle);
    }

    public function testContentElementType(): void
    {
        $this->assertSame('videojs', VideojsController::TYPE);
    }

    #[DataProvider('skinStyleProvider')]
    public function testBuildSkinStyle(int|null $width, int|null $height, string $expected): void
    {
        $method = new \ReflectionMethod(VideojsController::class, 'buildSkinStyle');

        $this->assertSame($expected, $method->invoke(null, $width, $height));
    }

    /**
     * @return iterable<string, array{0: int|null, 1: int|null, 2: string}>
     */
    public static function skinStyleProvider(): iterable
    {
        yield 'no size' => [null, null, 'aspect-ratio: 16 / 9'];
        yield 'width and height' => [640, 360, 'aspect-ratio: 640 / 360; max-width: 640px'];
        yield 'width only' => [800, null, 'aspect-ratio: 16 / 9; max-width: 800px'];
        yield 'height only' => [null, 360, 'aspect-ratio: 16 / 9'];
    }
}
