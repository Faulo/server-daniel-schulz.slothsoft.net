<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Slothsoft\Core\IO\Writable\Delegates\ChunkWriterFromChunksDelegate;
use Slothsoft\Farah\Exception\HttpDownloadAssetException;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Http\StatusCode;
use Slothsoft\Farah\Kernel;
use Slothsoft\Farah\Module\Asset\AssetArguments;
use Slothsoft\Farah\Module\Asset\AssetArgumentsInterface;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\DOMWriter\AssetHref;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\ChunkWriterResultBuilder;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileInfoResultBuilder;
use SplFileInfo;

final class APKInfoBuilder implements ExecutableBuilderStrategyInterface {
    
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        
        $project = $typedArgs->get('project');
        $branch = $typedArgs->get('branch');
        $version = $typedArgs->get('version');
        
        if ($branch !== '' || $version !== '') {
            if ($branch === '' || $version === '') {
                throw new HttpStatusException('Specify both branch and version.', StatusCode::STATUS_BAD_REQUEST);
            }
            foreach (self::findBuilds($project) as [$buildBranch, $buildVersion, $file]) {
                if ($branch === $buildBranch && $version === $buildVersion) {
                    throw new HttpDownloadAssetException(new ExecutableStrategies(new FileInfoResultBuilder($file)));
                }
            }
            throw new HttpStatusException('APK build not found.', StatusCode::STATUS_NOT_FOUND);
        }
        
        $url = $context->createUrl();
        
        $writer = new ChunkWriterFromChunksDelegate(static function () use ($url, $project): iterable {
            yield json_encode((object) self::index($url, $project), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        });
        
        return new ExecutableStrategies(new ChunkWriterResultBuilder($writer, 'builds.json'));
    }
    
    /** @return iterable<array{string, string, SplFileInfo}> */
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
            if (preg_match('~^((?:[^./][^/]*/)*[^./][^/]*)/([a-fA-F0-9]{7,64})\.apk$~Du', $path, $matches)) {
                yield [$matches[1], $matches[2], $file];
            }
        }
    }
    
    private static function index(FarahUrl $assetUrl, string $project): array {
        $builds = [];
        foreach (self::findBuilds($project) as [$branch, $version, $file]) {
            $requestUrl = Kernel::getCurrentRequest()->getUri();
            $versionArgs = FarahUrlArguments::createFromValueList([
                'project' => $project,
                'branch' => $branch,
                'version' => $version,
            ]);
            $versionUrl = $assetUrl->withQueryArguments($versionArgs);
            
            $builds[$branch][] = [
                'version' => $version,
                'sizeBytes' => $file->getSize(),
                'modifiedAt' => gmdate(DATE_ATOM, $file->getMTime()),
                'downloadUrl' => $requestUrl->getScheme() . '://' . $requestUrl->getHost() . AssetHref::fromUrl($versionUrl)
            ];
        }
        foreach (array_keys($builds) as $branch) {
            usort($builds[$branch], static fn(array $a, array $b): int => $b['modifiedAt'] <=> $a['modifiedAt']
                ?: strcmp($a['version'], $b['version']));
        }
        return $builds;
    }
}
