<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use Exception;
use GuzzleHttp\Psr7\Uri;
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
     * @runInSeparateProcess
     * @throws Exception
     */
    public function testBranchPickerAndPlayerFiles(): void {
        $data = temp_dir(__CLASS__);
        ServerEnvironment::setDataDirectory($data);
        $project = "$data/builds/SnowGlobe";
        $html = "$project/main/html";
        mkdir("$html/Build", 0777, true);
        mkdir("$project/preview+qa/html/Build", 0777, true);
        mkdir("$project/legacy/html", 0777, true);
        mkdir("$project/android/html", 0777, true);
        file_put_contents("$project/main/nightly.apk", 'android');
        file_put_contents("$project/android/preview.apk", 'android only');
        $loaderPath = 'Build/demo.loader.js';
        $player = <<<HTML
            <!DOCTYPE html>
            <html lang="en"><body>
                <canvas id="unity-canvas" width="960" height="600"></canvas>
                <script src="$loaderPath"></script>
                <script>
                    createUnityInstance(document.querySelector("#unity-canvas"), {
                        dataUrl: "Build/demo.data.unityweb",
                        companyName: "Studio",
                        productName: "Example",
                        productVersion: "1.2",
                    });
                </script>
            </body></html>
            HTML;
        file_put_contents("$html/index.html", $player);
        touch("$html/index.html", 1100000000);
        file_put_contents("$project/preview+qa/html/index.html", str_replace('"1.2"', '"1.3"', $player));
        touch("$project/preview+qa/html/index.html", 1200000000);
        file_put_contents("$project/legacy/html/index.html", str_replace('productVersion: "1.2",', '', $player));
        touch("$project/legacy/html/index.html", 1000000000);
        file_put_contents("$project/preview+qa/html/$loaderPath", '/* preview */');
        file_put_contents("$html/$loaderPath", 'function createUnityInstance() {}');
        file_put_contents("$html/Build/demo.data.unityweb", "\x00\x01\xff");
        symlink("$project/main/nightly.apk", "$html/leak.apk");

        $picker = (string) $this->get('/Games/SnowGlobe/')->getBody();
        $this->assertStringContainsString('href="/Games/SnowGlobe/WebGL/main/"', $picker);
        $this->assertStringContainsString('href="/Games/SnowGlobe/WebGL/preview%2Bqa/"', $picker);
        $text = strip_tags($picker);
        $this->assertStringContainsString('Play main · v1.2 · 2004-11-09 11:33:20 UTC', $text);
        $this->assertStringContainsString('Play preview+qa · v1.3 · 2008-01-10 21:20:00 UTC', $text);
        $this->assertStringContainsString('Play legacy · 2001-09-09 01:46:40 UTC', $text);
        $this->assertStringContainsString('Download main · nightly · 7 B', $text);
        $preview = (string) $this->get('/Games/SnowGlobe/WebGL/preview%2Bqa/')->getBody();
        $previewLoader = '/slothsoft@daniel-schulz.slothsoft.net/webgl/SnowGlobe/preview%2Bqa/' . $loaderPath;
        $this->assertStringContainsString('src="' . $previewLoader . '"', $preview);
        $this->assertSame('/* preview */', (string) $this->get($previewLoader)->getBody());
        $this->assertStringNotContainsString('/Games/SnowGlobe/WebGL/android/', $picker);
        $this->assertStringContainsString('/Games/SnowGlobe/Builds?branch=main', $picker);
        $this->assertStringNotContainsString('/Games/SnowGlobe/Builds?branch=preview', $picker);
        $this->assertSame('/Games/SnowGlobe/', $this->get('/Games/SnowGlobe/WebGL/')->getHeaderLine('Location'));
        $base = '/slothsoft@daniel-schulz.slothsoft.net/webgl/SnowGlobe/main/';
        $page = $this->get('/Games/SnowGlobe/WebGL/main/');
        $this->assertSame(200, $page->getStatusCode());
        $body = (string) $page->getBody();
        $this->assertStringContainsString('Example v1.2', $body);
        $this->assertStringContainsString('href="/Games/SnowGlobe/"', $body);
        $this->assertStringContainsString('<canvas id="unity-canvas"', $body);
        $this->assertStringContainsString('<base href="' . $base . '"', $body);
        $this->assertStringContainsString('src="' . $base . 'Build/demo.loader.js"', $body);
        $this->assertStringContainsString('dataUrl: "Build/demo.data.unityweb"', $body);
        $loader = $this->get($base . $loaderPath);
        $this->assertStringStartsWith('application/javascript', $loader->getHeaderLine('Content-Type'));
        $this->assertSame('function createUnityInstance() {}', (string) $loader->getBody());
        $this->assertSame("\x00\x01\xff", (string) $this->get($base . 'Build/demo.data.unityweb')->getBody());
        $this->assertSame(404, $this->get($base . 'nightly.apk')->getStatusCode());
        $this->assertSame(404, $this->get($base . 'leak.apk')->getStatusCode());
    }

    /**
     * @runInSeparateProcess
     * @throws Exception
     */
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
