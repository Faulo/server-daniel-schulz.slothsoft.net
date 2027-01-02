<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * BuildParameterFilterTest
 *
 * @see BuildParameterFilter
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(BuildParameterFilter::class)]
final class BuildParameterFilterTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(BuildParameterFilter::class), 'Failed to load class ' . BuildParameterFilter::class . '.');
    }
}