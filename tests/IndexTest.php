<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz;

use DOMDocument;
use Slothsoft\Farah\Http\MessageFactory;
use Slothsoft\Farah\RequestStrategy\LookupPageStrategy;
use Slothsoft\FarahTesting\Module\AbstractTestCase;

final class IndexTest extends AbstractTestCase {
    
    public function testIndex() {
        $request = MessageFactory::createServerRequest();
        $request = $request->withUri($request->getUri()->withPath('/'));
        $requestStrategy = new LookupPageStrategy();
        $response = $requestStrategy->process($request);
        
        $this->assertSame(200, $response->getStatusCode());
        
        $doc = new DOMDocument();
        $this->assertTrue($doc->loadXML((string) $response->getBody()));
    }
}
