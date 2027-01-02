<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use Exception;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Psr\Http\Message\ResponseInterface;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\FarahUrl\FarahUrlStreamIdentifier;
use Slothsoft\Farah\Http\MessageFactory;
use Slothsoft\Farah\Module\Module;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\Farah\RequestStrategy\LookupPageStrategy;
use Slothsoft\FarahTesting\Module\AbstractTestCase;

final class WebGLInfoBuilderTest extends AbstractTestCase {

    private function get(string $path): ResponseInterface {
        Module::clearAllCachedAssets();
        $request = MessageFactory::createCustomRequest('GET', new Uri('https://portfolio.test' . $path));
        $strategy = str_contains($path, '@')
            ? new LookupAssetStrategy()
            : new LookupPageStrategy(defaultStream: FarahUrlStreamIdentifier::createHtml());
        return $strategy->process($request);
    }

    /**
     * @throws Exception
     */
    #[RunInSeparateProcess]
    public function testWebGLBuildsInSharedDirectory(): void {
        $data = temp_dir(__CLASS__);
        ServerEnvironment::setDataDirectory($data);
        $root = "$data/builds";
        mkdir("$root/Example/main/html/Build", 0777, true);
        $loader = 'Build/UnityLoader.js';
        file_put_contents("$root/Example/main/html/index.html", "<html lang=\"en\"><body><script src=\"$loader\"></script></body></html>");
        file_put_contents("$root/Example/main/html/Build/Game.json", '{"productName":"Demo","companyName":"Studio","productVersion":"1.0"}');
        mkdir("$root/SnowGlobe/main", 0777, true);
        file_put_contents("$root/SnowGlobe/main/abcdef0.apk", 'apk');

        $url = FarahUrl::createFromReference('farah://slothsoft@daniel-schulz.slothsoft.net/api/webgl?project=Example&branch=main');
        $result = Module::resolveToResult($url);
        $this->assertSame('application/xml', $result->lookupMimeType());
        $document = $result->lookupDOMWriter()->toDocument();
        $this->assertSame(1, $document->getElementsByTagName('build-info')->length);
        $this->assertSame('Example', $document->getElementsByTagName('project')->item(0)->textContent);
        $build = $document->getElementsByTagName('build-info')->item(0);
        $this->assertSame('main', $build->getAttribute('branch'));
        $this->assertSame('Demo', $build->getAttribute('name'));
        $this->assertSame('Studio', $build->getAttribute('credits'));
        $this->assertSame('2019', $build->getAttribute('unityVersion'));

        $page = FarahUrl::createFromReference('/pages/webgl-build?project=Example&branch=main', $url);
        $body = Module::resolveToResult($page)->lookupStringWriter()->toString();
        $this->assertStringContainsString('Demo v1.0', $body);
        $this->assertStringContainsString('src="/slothsoft@daniel-schulz.slothsoft.net/webgl/Example/main/Build/UnityLoader.js"', $body);
    }
}
