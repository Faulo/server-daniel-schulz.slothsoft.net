<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz;

use DOMDocument;
use Slothsoft\Farah\Http\MessageFactory;
use Slothsoft\Farah\Kernel;
use Slothsoft\Farah\RequestStrategy\LookupPageStrategy;
use Slothsoft\FarahTesting\Module\AbstractTestCase;

final class IndexTest extends AbstractTestCase {
    
    /** @runInSeparateProcess */
    public function testIndex(): void {
        $request = MessageFactory::createServerRequest();
        $request = $request->withUri($request->getUri()->withPath('/'));
        $requestStrategy = new LookupPageStrategy();
        $response = $requestStrategy->process($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertFalse(Kernel::shouldTrack($request));
        $doc = new DOMDocument();
        $this->assertTrue($doc->loadXML((string) $response->getBody()));
        $this->assertSame('en-us', $doc->documentElement->getAttribute('lang'));
        $this->assertSame('News', $doc->getElementsByTagName('h1')->item(0)?->textContent);
    }
}
