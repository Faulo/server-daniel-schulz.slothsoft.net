<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use Exception;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\ResponseInterface;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\FarahUrl\FarahUrlStreamIdentifier;
use Slothsoft\Farah\Http\MessageFactory;
use Slothsoft\Farah\RequestStrategy\LookupPageStrategy;
use Slothsoft\FarahTesting\Module\AbstractTestCase;

final class APKInfoBuilderTest extends AbstractTestCase {

    private const string INDEX = '/Games/SnowGlobe/Builds';

    private function get(string $path): ResponseInterface {
        $request = MessageFactory::createCustomRequest('GET', new Uri('https://portfolio.test' . $path));
        $strategy = new LookupPageStrategy(defaultStream: FarahUrlStreamIdentifier::createHtml());
        return $strategy->process($request);
    }

    /**
     * @runInSeparateProcess
     * @throws Exception
     */
    public function testLatestDownloadPerBranch(): void {
        $data = temp_dir(__CLASS__);
        ServerEnvironment::setDataDirectory($data);
        $root = "$data/builds/SnowGlobe";
        mkdir("$root/main", 0777, true);
        mkdir("$root/qa+test");
        mkdir("$root/empty");
        file_put_contents("$root/main/0.apk", 'older');
        file_put_contents("$root/main/b.apk", 'newer');
        file_put_contents("$root/main/a.apk", 'tie');
        touch("$root/main/0.apk", 1000000000);
        touch("$root/main/b.apk", 1100000000);
        touch("$root/main/a.apk", 1100000000);
        $preview = str_repeat('preview', 200);
        file_put_contents("$root/qa+test/preview", $preview);
        touch("$root/qa+test/preview", 1200000000);

        $page = (string) $this->get('/Games/SnowGlobe/')->getBody();
        $this->assertSame(2, substr_count($page, self::INDEX . '?branch='));
        $this->assertStringContainsString('<h2>Latest APKs</h2>', $page);
        $this->assertStringContainsString('<span class="build-version">a</span>', $page);
        $this->assertStringContainsString('<span class="build-version">preview</span>', $page);
        $this->assertStringNotContainsString('<span class="build-version">b</span>', $page);
        $this->assertStringContainsString('href="/Games/SnowGlobe/Builds?branch=main"', $page);
        $this->assertStringContainsString('href="/Games/SnowGlobe/Builds?branch=qa%2Btest"', $page);
        $this->assertStringContainsString('title="3 bytes">3 B</span>', $page);
        $this->assertStringContainsString('title="1,400 bytes">1.4 kB</span>', $page);
        $this->assertStringContainsString('datetime="2004-11-09T11:33:20+00:00">2004-11-09 11:33:20 UTC</time>', $page);
        $this->assertStringContainsString('datetime="2008-01-10T21:20:00+00:00">2008-01-10 21:20:00 UTC</time>', $page);

        $index = json_decode((string) $this->get(self::INDEX)->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['a', 'b', '0'], array_column($index['main'], 'version'));
        $latest = $this->get(self::INDEX . '?branch=main');
        $this->assertSame(200, $latest->getStatusCode());
        $this->assertStringContainsString('attachment; filename="a.apk"', $latest->getHeaderLine('Content-Disposition'));
        $this->assertSame('tie', (string) $latest->getBody());
        $this->assertSame($preview, (string) $this->get(self::INDEX . '?branch=qa%2Btest')->getBody());
        $this->assertSame('older', (string) $this->get(self::INDEX . '?branch=main&version=0')->getBody());
        $this->assertSame(404, $this->get(self::INDEX . '?branch=empty')->getStatusCode());
        $this->assertSame(404, $this->get(self::INDEX . '?branch=main&version=missing')->getStatusCode());
        $this->assertSame(400, $this->get(self::INDEX . '?version=0')->getStatusCode());
    }
}
