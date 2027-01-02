<?php
declare(strict_types = 1);

namespace Slothsoft\Server\DanielSchulz\Assets;

use Slothsoft\Core\XML\LeanElement;
use Slothsoft\Farah\Exception\AssetPathNotFoundException;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\PathResolverStrategy\PathResolverStrategyInterface;
use Slothsoft\Farah\Module\Manifest\ManifestVocabulary;

final class WebGLPathResolver implements PathResolverStrategyInterface {

    public function loadChildren(AssetInterface $context): iterable {
        // The picker lists builds via /api/webgl. Resolve player files only on demand.
        return [];
    }

    public function resolvePath(AssetInterface $context, string $name): LeanElement {
        if ($name === '' || $name[0] === '.' || strpbrk($name, "/\\\0") !== false) {
            throw new AssetPathNotFoundException($context, $name);
        }

        $depth = count($context->getUrlPath()->getSegments());
        if ($depth === 1) {
            $path = BuildDirectory::projects()[$name] ?? throw new AssetPathNotFoundException($context, $name);
        } else {
            $path = $context->getFileInfo()->getPathname() . DIRECTORY_SEPARATOR . $name;
        }
        if (is_link($path)) {
            throw new AssetPathNotFoundException($context, $name);
        }

        // /webgl/<project>/<branch>/ maps to the export, never the adjacent downloads.
        if ($depth === 2) {
            $path .= DIRECTORY_SEPARATOR . BuildInfo::PLAYER_DIRECTORY;
            if (! BuildInfo::isPlayerDirectory($path)) {
                throw new AssetPathNotFoundException($context, $name);
            }
        }

        $attributes = [
            ManifestVocabulary::ATTR_NAME => $name,
            ManifestVocabulary::ATTR_REALPATH => $path
        ];
        if (is_dir($path)) {
            $attributes[ManifestVocabulary::ATTR_PATH_RESOLVER] = self::class;
            $child = LeanElement::createOneFromArray(ManifestVocabulary::TAG_DIRECTORY, $attributes);
        } elseif ($depth >= 3 && is_file($path) && is_readable($path)) {
            $child = LeanElement::createOneFromArray(ManifestVocabulary::TAG_RESOURCE, $attributes);
        } else {
            throw new AssetPathNotFoundException($context, $name);
        }
        $context->normalizeManifestElement($child);
        return $child;
    }
}
