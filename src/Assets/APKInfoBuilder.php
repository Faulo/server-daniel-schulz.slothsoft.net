<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use DOMDocument;
use Exception;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Slothsoft\Core\IO\Writable\Delegates\ChunkWriterFromChunksDelegate;
use Slothsoft\Core\IO\Writable\Delegates\DOMWriterFromDocumentDelegate;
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
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\FileInfoResultBuilder;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\MapResultBuilder;
use Slothsoft\Farah\Module\Result\StreamBuilderStrategy\ChunkWriterStreamBuilder;
use Slothsoft\Farah\Module\Result\StreamBuilderStrategy\DOMWriterStreamBuilder;
use SplFileInfo;

final class APKInfoBuilder implements ExecutableBuilderStrategyInterface {
    
    /** @throws Exception */
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        
        $project = $typedArgs->get('project');
        $branch = $typedArgs->get('branch');
        $version = $typedArgs->get('version');
        
        if ($branch === '' && $version !== '') {
            throw new HttpStatusException('Specify a branch for this version.', StatusCode::STATUS_BAD_REQUEST);
        }
        if ($branch !== '') {
            $versions = self::versions(self::filesByBranch($project)[$branch] ?? []);
            $file = $version === ''
                ? reset($versions)
                : $versions[$version] ?? null;
            if (! $file) {
                throw new HttpStatusException('Build not found.', StatusCode::STATUS_NOT_FOUND);
            }
            throw new HttpDownloadAssetException(new ExecutableStrategies(new FileInfoResultBuilder($file)));
        }
        
        $url = $context->createUrl();
        
        $writer = new ChunkWriterFromChunksDelegate(static function () use ($url, $project): iterable {
            yield json_encode((object) self::index($url, $project), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        });
        
        $branches = new DOMWriterFromDocumentDelegate(static function () use ($project): DOMDocument {
            $document = new DOMDocument();
            $root = $document->appendChild($document->createElement('branches'));
            foreach (self::filesByBranch($project) as $branch => $entries) {
                $versions = self::versions($entries);
                $latest = reset($versions);
                $node = $document->createElement('branch');
                $node->setAttribute('name', (string) $branch);
                $node->setAttribute('query', '?branch=' . rawurlencode((string) $branch));
                $node->setAttribute('version', (string) key($versions));
                $node->setAttribute('modifiedAt', gmdate(DATE_ATOM, $latest->getMTime()));
                $node->setAttribute('sizeBytes', (string) $latest->getSize());
                $root->appendChild($node);
            }
            return $document;
        });

        return new ExecutableStrategies(new MapResultBuilder(new ChunkWriterStreamBuilder($writer, 'builds.json'), [
            'xml' => new DOMWriterStreamBuilder($branches, 'branches')
        ]));
    }
    
    /**
     * @return array<array-key, array<array-key, SplFileInfo>>
     * @throws Exception
     */
    private static function filesByBranch(string $project): array {
        $root = BuildDirectory::projects()[$project] ?? null;
        if ($root === null) {
            return [];
        }
        
        $directory = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($directory);
        $files->setMaxDepth(1);
        $branches = [];
        foreach ($files as $file) {
            if ($file->isLink() || ! $file->isFile() || ! $file->isReadable()) {
                continue;
            }
            $parts = explode(DIRECTORY_SEPARATOR, substr($file->getPathname(), strlen($root) + 1));
            if (count($parts) === 2) {
                [$branch, $filename] = $parts;
                $branches[$branch][$filename] = $file;
            }
        }

        return $branches;
    }

    /**
     * @param array<array-key, SplFileInfo> $entries
     * @return array<array-key, SplFileInfo> Files keyed by version, newest first.
     */
    private static function versions(array $entries): array {
        $stems = array_map(static fn(SplFileInfo $file): string => pathinfo($file->getFilename(), PATHINFO_FILENAME), $entries);
        $counts = array_count_values($stems);
        $versions = [];
        foreach ($entries as $filename => $file) {
            $version = $stems[$filename];
            // Keep every file addressable when several share a version.
            if ($version === '' || $counts[$version] > 1 || isset($entries[$version])) {
                $version = $file->getFilename();
            }
            $versions[$version] = $file;
        }
        uksort($versions, static fn(string $a, string $b): int => $versions[$b]->getMTime() <=> $versions[$a]->getMTime() ?: strcmp($a, $b));
        return $versions;
    }
    
    /** @throws Exception */
    private static function index(FarahUrl $assetUrl, string $project): array {
        $builds = [];
        foreach (self::filesByBranch($project) as $branch => $entries) {
            foreach (self::versions($entries) as $version => $file) {
                $versionArgs = FarahUrlArguments::createFromValueList([
                    'project' => $project,
                    'branch' => (string) $branch,
                    'version' => (string) $version
                ]);
                $versionUrl = $assetUrl->withQueryArguments($versionArgs);

                $builds[$branch][] = [
                    'version' => (string) $version,
                    'sizeBytes' => $file->getSize(),
                    'modifiedAt' => gmdate(DATE_ATOM, $file->getMTime()),
                    'downloadUrl' => (string) Kernel::createPublicAssetUrl($versionUrl)
                ];
            }
        }
        return $builds;
    }
}
