<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz;

use Exception;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\ResponseInterface;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\Http\MessageFactory;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\Farah\RequestStrategy\LookupPageStrategy;
use Slothsoft\FarahTesting\Module\AbstractTestCase;

final class SnowGlobeTest extends AbstractTestCase {

    private const string INDEX = 'https://portfolio.test/Games/SnowGlobe/Builds';

    private function get(string $url): ResponseInterface {
        $request = MessageFactory::createCustomRequest('GET', new Uri($url));
        $strategy = new LookupPageStrategy();
        return $strategy->process($request);
    }

    /** @runInSeparateProcess */
    public function testUnlistedGamePage(): void {
        $response = $this->get('https://portfolio.test/Games/SnowGlobe/');
        $this->assertSame(200, $response->getStatusCode());
        $body = (string) $response->getBody();
        $this->assertStringContainsString('<h1>SnowGlobe</h1>', $body);
        $this->assertStringContainsString('href="https://github.com/Faulo/SnowGlobe"', $body);
        $this->assertStringContainsString('href="/Games/SnowGlobe/Builds"', $body);

        $strategy = new LookupPageStrategy();
        $game = $strategy->lookupPageNode('/Games/SnowGlobe/');
        $this->assertFalse($game->hasAttribute('status-public'));
        $this->assertSame('CursedBroom', $game->previousElementSibling->getAttribute('name'));
    }

    /**
     * @runInSeparateProcess
     * @throws Exception
     */
    public function testMissingDirectory(): void {
        ServerEnvironment::setDataDirectory(temp_dir(__CLASS__));
        $response = $this->get(self::INDEX);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('{}', (string) $response->getBody());
    }

    /**
     * @runInSeparateProcess
     * @throws Exception
     */
    public function testBuildsAndDownloads(): void {
        $data = temp_dir(__CLASS__);
        ServerEnvironment::setDataDirectory($data);
        $root = "$data/builds/SnowGlobe";
        mkdir("$root/feature/ski+test", 0777, true);
        mkdir("$root/main");
        $version = str_repeat('a', 40);
        $latest = str_repeat('b', 40);
        file_put_contents("$root/feature/ski+test/$version.apk", 'feature build');
        file_put_contents("$root/main/$version.apk", 'older build');
        file_put_contents("$root/main/$latest.apk", 'newer build');
        touch("$root/main/$version.apk", 1000000000);
        touch("$root/main/$latest.apk", 1100000000);
        file_put_contents("$root/main/notes.txt", 'private');
        file_put_contents("$root/main/unrelated.apk", '');
        file_put_contents("$root/$version.apk", '');
        mkdir("$data/builds/Other/main", 0777, true);
        file_put_contents("$data/builds/Other/main/$version.apk", 'other project');

        $response = $this->get('https://portfolio.test:80/Games/SnowGlobe/Builds');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));
        $builds = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertEqualsCanonicalizing(['feature/ski+test', 'main'], array_keys($builds));
        $this->assertSame([$latest, $version], array_column($builds['main'], 'version'));
        $this->assertSame([$version], array_column($builds['feature/ski+test'], 'version'));
        $build = $builds['main'][0];
        $this->assertEqualsCanonicalizing(['version', 'sizeBytes', 'modifiedAt', 'downloadUrl'], array_keys($build));
        $this->assertSame(strlen('newer build'), $build['sizeBytes']);
        $this->assertSame(gmdate(DATE_ATOM, 1100000000), $build['modifiedAt']);

        $url = new Uri($builds['feature/ski+test'][0]['downloadUrl']);
        $this->assertSame('https', $url->getScheme());
        $this->assertSame('portfolio.test', $url->getHost());
        $this->assertNull($url->getPort());
        $this->assertSame('/slothsoft@daniel-schulz.slothsoft.net/api/build', $url->getPath());
        $request = MessageFactory::createCustomRequest('GET', $url);
        $strategy = new LookupAssetStrategy();
        $download = $strategy->process($request);
        $this->assertSame(200, $download->getStatusCode());
        $this->assertStringStartsWith("attachment; filename=\"$version.apk\"", $download->getHeaderLine('Content-Disposition'));
        $this->assertSame('feature build', (string) $download->getBody());

        $main = self::INDEX . "?branch=main&version=$version";
        $this->assertSame('older build', (string) $this->get($main)->getBody());
        $this->assertSame('older build', (string) $this->get($main . '&project=Other')->getBody());
        $this->assertSame('newer build', (string) $this->get(self::INDEX . "?branch=main&version=$latest")->getBody());
        $this->assertSame(400, $this->get(self::INDEX . '?branch=main')->getStatusCode());
        $this->assertSame(400, $this->get(self::INDEX . "?version=$version")->getStatusCode());
        foreach (['branch=main&version=unrelated', "branch=main/..&version=$version", "branch=missing&version=$version"] as $invalid) {
            $this->assertSame(404, $this->get(self::INDEX . '?' . $invalid)->getStatusCode());
        }
    }
}
