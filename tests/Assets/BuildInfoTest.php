<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * BuildInfoTest
 *
 * @see BuildInfo
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(BuildInfo::class)]
final class BuildInfoTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(BuildInfo::class), 'Failed to load class ' . BuildInfo::class . '.');
    }
}