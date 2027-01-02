<?php
declare(strict_types = 1);
namespace Slothsoft\Server\DanielSchulz\Assets;

use DOMDocument;
use Slothsoft\Core\IO\Writable\Delegates\DOMWriterFromDocumentDelegate;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetArguments;
use Slothsoft\Farah\Module\Asset\AssetArgumentsInterface;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\DOMWriterResultBuilder;

final class WebGLInfoBuilder implements ExecutableBuilderStrategyInterface {
    
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, AssetArgumentsInterface $typedArgs): ExecutableStrategies {
        assert($typedArgs instanceof AssetArguments);
        $project = $typedArgs->get('project');
        $branch = $typedArgs->get('branch');
        
        $writer = new DOMWriterFromDocumentDelegate(static function () use ($context, $args, $project, $branch): DOMDocument {
            $targetDoc = new DOMDocument();
            $targetDoc->documentURI = (string) $context->createRealUrl($args);
            $rootNode = $targetDoc->createElement('builds');
            $rootNode->setAttribute('url', (string) $context->createUrl($args));
            $projects = [];
            foreach (BuildInfo::loadBuilds($project, $branch) as $build) {
                $projects[$build->project] = true;
                $url = $context->createUrl(FarahUrlArguments::createFromValueList([
                    'project' => $build->project,
                    'branch' => $build->branch
                ]));
                $buildNode = $targetDoc->createElement('build-info');
                $buildNode->setAttribute('url', (string) $url);
                foreach ($build->getAttributes() as $key => $val) {
                    $buildNode->setAttribute($key, (string) $val);
                }
                if ($build->indexDocument) {
                    $base = $context->getManifest()->createUrl('/webgl')->toAssetHref();
                    $buildNode->setAttribute('base', $base . '/' . rawurlencode($build->project) . '/' . rawurlencode($build->branch) . '/');
                    $buildNode->appendChild($targetDoc->importNode($build->indexDocument->documentElement, true));
                }
                $rootNode->appendChild($buildNode);
            }
            foreach (array_keys($projects) as $project) {
                $node = $targetDoc->createElement('project');
                $node->textContent = $project;
                $rootNode->appendChild($node);
            }
            $targetDoc->appendChild($rootNode);
            return $targetDoc;
        });
        $resultBuilder = new DOMWriterResultBuilder($writer, 'builds.xml');
        return new ExecutableStrategies($resultBuilder);
    }
}

