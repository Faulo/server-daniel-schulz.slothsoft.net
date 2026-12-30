<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz;

use Exception;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\ResponseInterface;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\Http\MessageFactory;
use Slothsoft\Farah\RequestStrategy\LookupPageStrategy;
use Slothsoft\FarahTesting\Module\AbstractTestCase;
use ZipArchive;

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
        $this->assertSame('[]', (string) $response->getBody());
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
        $hash = str_repeat('a', 40);
        $path = "$root/feature/ski+test/$hash.apk";
        $apk = new ZipArchive();
        $this->assertTrue($apk->open($path, ZipArchive::CREATE));
        $apk->addFromString('META-INF/com.android.games.engine.build_fingerprint', '6000.3.31f1;IL2CPP;Release;AppEntry:2');
        $apk->addFromString('assets/bin/Data/boot.config', 'build-guid=' . str_repeat('b', 32));
        $apk->addFromString('lib/arm64-v8a/libunity.so', '');
        $apk->close();
        file_put_contents("$root/main/$hash.apk", 'older build');
        touch("$root/main/$hash.apk", 1000000000);
        file_put_contents("$root/main/notes.txt", 'private');
        file_put_contents("$root/main/unrelated.apk", '');
        file_put_contents("$root/$hash.apk", '');
        mkdir("$data/builds/Other/main", 0777, true);
        file_put_contents("$data/builds/Other/main/$hash.apk", 'other project');

        $response = $this->get(self::INDEX);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));
        $builds = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['feature/ski+test', 'main'], array_column($builds, 'branch'));
        $build = $builds[0];
        $this->assertSame($hash, $build['commit']);
        $this->assertSame(filesize($path), $build['sizeBytes']);
        $this->assertSame(hash_file('sha256', $path), $build['sha256']);
        $this->assertSame('6000.3.31f1', $build['unityVersion']);
        $this->assertSame('IL2CPP', $build['scriptingBackend']);
        $this->assertSame('Release', $build['configuration']);
        $this->assertSame(str_repeat('b', 32), $build['buildGuid']);
        $this->assertSame(['arm64-v8a'], $build['abis']);
        $this->assertStringStartsWith(self::INDEX . '?', $build['downloadUrl']);
        $download = $this->get($build['downloadUrl']);
        $this->assertSame(200, $download->getStatusCode());
        $this->assertStringStartsWith("attachment; filename=\"$hash.apk\"", $download->getHeaderLine('Content-Disposition'));
        $this->assertSame(file_get_contents($path), (string) $download->getBody());
        $this->assertSame('older build', (string) $this->get($builds[1]['downloadUrl'])->getBody());
        $this->assertSame('older build', (string) $this->get($builds[1]['downloadUrl'] . '&project=Other')->getBody());
        foreach (['main/notes.txt', 'main/unrelated.apk', "main/../$hash.apk", "missing/$hash.apk"] as $invalid) {
            $this->assertSame(404, $this->get(self::INDEX . '?download=' . rawurlencode($invalid))->getStatusCode());
        }
    }
}
