<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Slothsoft\Core\CacheDirectoryStorage;
use Slothsoft\Core\Configuration\ConfigurationRequiredException;
use Slothsoft\Core\IO\Writable\Delegates\ChunkWriterFromChunksDelegate;
use Slothsoft\Farah\Exception\HttpDownloadAssetException;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Http\StatusCode;
use Slothsoft\Farah\Kernel;
use Slothsoft\Farah\Module\Asset\AssetArguments;
use Slothsoft\Farah\Module\Asset\AssetArgumentsInterface;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\ChunkWriterResultBuilder;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileInfoResultBuilder;
use SplFileInfo;
use ZipArchive;

final class APKInfoBuilder implements ExecutableBuilderStrategyInterface {

    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        $project = $typedArgs->get('project');
        if ($args->has('download')) {
            // Only serve files discovered by the index, never a path supplied by the caller.
            foreach (self::findBuilds($project) as $path => $file) {
                if ($path === $args->get('download')) {
                    throw new HttpDownloadAssetException(new ExecutableStrategies(new FileInfoResultBuilder($file)));
                }
            }
            throw new HttpStatusException('APK build not found.', StatusCode::STATUS_NOT_FOUND);
        }

        $writer = new ChunkWriterFromChunksDelegate(static function () use ($project) {
            yield json_encode(self::index($project), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        });
        return new ExecutableStrategies(new ChunkWriterResultBuilder($writer, 'builds.json'));
    }

    /** @return iterable<string, SplFileInfo> */
    private static function findBuilds(string $project): iterable {
        $root = BuildDirectory::projects()[$project] ?? null;
        if ($root === null) {
            return;
        }

        $directory = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
        foreach (new RecursiveIteratorIterator($directory) as $file) {
            if ($file->isLink() || ! $file->isFile() || ! $file->isReadable()) {
                continue;
            }
            $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
            if (preg_match('~^(?:[^./][^/]*/)+[a-fA-F0-9]{7,64}\.apk$~Du', $path)) {
                yield $path => $file;
            }
        }
    }

    private static function index(string $project): array {
        $indexPath = '/Games/' . rawurlencode($project) . '/Builds';
        try {
            $uri = Kernel::getCurrentRequest()->getUri();
            $url = (string) $uri->withPath($indexPath)->withQuery('')->withFragment('');
        } catch (ConfigurationRequiredException) {
            $url = 'https://daniel-schulz.slothsoft.net' . $indexPath;
        }

        $cache = new CacheDirectoryStorage('apk-metadata-v1');
        $builds = [];
        foreach (self::findBuilds($project) as $path => $file) {
            $modified = $file->getMTime();
            $key = $file->getPathname() . ':' . $file->getSize() . ':' . $modified;
            $metadata = $cache->retrieveJSON($key, $modified);
            if ($metadata === null) {
                $metadata = self::metadata($file);
                $cache->storeJSON($key, $metadata, $modified);
            }
            $builds[] = [
                'branch' => dirname($path),
                'commit' => $file->getBasename('.apk'),
                'filename' => $file->getFilename(),
                'sizeBytes' => $file->getSize(),
                'modifiedAt' => gmdate(DATE_ATOM, $modified),
                'downloadUrl' => $url . '?download=' . rawurlencode($path)
            ] + $metadata;
        }
        usort($builds, static fn(array $a, array $b): int => $b['modifiedAt'] <=> $a['modifiedAt'] ?: $a['downloadUrl'] <=> $b['downloadUrl']);
        return $builds;
    }

    private static function metadata(SplFileInfo $file): array {
        $metadata = ['sha256' => hash_file('sha256', $file->getPathname())];
        $apk = new ZipArchive();
        if ($apk->open($file->getPathname(), ZipArchive::RDONLY) !== true) {
            return $metadata;
        }

        $fingerprint = $apk->getFromName('META-INF/com.android.games.engine.build_fingerprint', 1024);
        if ($fingerprint && preg_match('/^([\w.]+);(\w+);(\w+)/', $fingerprint, $parts)) {
            [, $metadata['unityVersion'], $metadata['scriptingBackend'], $metadata['configuration']] = $parts;
        }
        $config = $apk->getFromName('assets/bin/Data/boot.config', 4096);
        if ($config && preg_match('/^build-guid=([a-f0-9]{32})/m', $config, $matches)) {
            $metadata['buildGuid'] = $matches[1];
        }
        $abis = [];
        for ($i = 0; $i < $apk->numFiles; $i++) {
            if (preg_match('~^lib/([\w-]+)/[^/]+\.so$~D', $apk->getNameIndex($i), $matches)) {
                $abis[$matches[1]] = true;
            }
        }
        $metadata['abis'] = array_keys($abis);
        $apk->close();
        return $metadata;
    }
}
