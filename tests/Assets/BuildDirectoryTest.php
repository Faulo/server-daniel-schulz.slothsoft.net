<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * BuildDirectoryTest
 *
 * @see BuildDirectory
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(BuildDirectory::class)]
final class BuildDirectoryTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(BuildDirectory::class), 'Failed to load class ' . BuildDirectory::class . '.');
    }
}