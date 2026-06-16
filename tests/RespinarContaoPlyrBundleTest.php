<?php

declare(strict_types=1);

/*
 * This file is part of Contao Plyr Bundle.
 *
 * (c) Hamid Peywasti 2024 <hamid@respinar.com>
 *
 * @license MIT
 */

namespace Respinar\ContaoPlyrBundle\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Respinar\ContaoPlyrBundle\Controller\ContentElement\PlyrController;
use Respinar\ContaoPlyrBundle\RespinarContaoPlyrBundle;

class RespinarContaoPlyrBundleTest extends TestCase
{
    public function testCanBeInstantiated(): void
    {
        $bundle = new RespinarContaoPlyrBundle();

        $this->assertInstanceOf(RespinarContaoPlyrBundle::class, $bundle);
    }

    public function testContentElementType(): void
    {
        $this->assertSame('plyr', PlyrController::TYPE);
    }

    #[DataProvider('resolutionProvider')]
    public function testExtractResolution(string $filename, string|null $expected): void
    {
        $method = new \ReflectionMethod(PlyrController::class, 'extractResolution');

        $this->assertSame($expected, $method->invoke(null, $filename));
    }

    /**
     * @return iterable<string, array{0: string, 1: string|null}>
     */
    public static function resolutionProvider(): iterable
    {
        yield '720p suffix' => ['video-720p.mp4', '720'];
        yield '1080p mixed case' => ['Movie_1080P.webm', '1080'];
        yield 'no resolution' => ['clip.mp4', null];
        yield 'resolution in the middle' => ['show-480p-final.mp4', '480'];
    }
}
