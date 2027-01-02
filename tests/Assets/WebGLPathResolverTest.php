<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * WebGLPathResolverTest
 *
 * @see WebGLPathResolver
 *
 * @internal
 *
 * @todo auto-generated
 */
final class WebGLPathResolverTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(WebGLPathResolver::class), 'Failed to load class ' . WebGLPathResolver::class . '.');
    }
}