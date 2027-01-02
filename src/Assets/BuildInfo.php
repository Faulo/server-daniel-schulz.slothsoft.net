<?php
declare(strict_types = 1);
namespace Slothsoft\Server\DanielSchulz\Assets;

use DOMDocument;
use RuntimeException;
use Slothsoft\Core\DOMHelper;
use Slothsoft\Core\FileSystem;

final class BuildInfo {
    
    public const string INDEX_FILE = '/index.html';
    
    public const string SETTINGS_FILE = '/Build/Game.json';

    public const string PLAYER_DIRECTORY = 'html';
    
    public static function loadBuilds(string $project, string $branch): iterable {
        foreach (BuildDirectory::projects() as $projectName => $directory) {
            foreach (BuildDirectory::directories($directory) as $branchName => $path) {
                $build = new self((string) $projectName, $branchName, $path . '/' . self::PLAYER_DIRECTORY);
                if (! $build->isValid()) {
                    continue;
                }
                if ($build->project === $project && ($branch === '' || $build->branch === $branch)) {
                    $build->load($branch !== '');
                }
                yield $build;
            }
        }
    }
    
    public ?array $settings = null;

    public ?DOMDocument $indexDocument = null;

    public ?string $unityVersion = null;

    private function __construct(public string $project, public string $branch, private readonly string $directory) {
    }
    
    public function getAttributes(): iterable {
        yield 'project' => $this->project;
        yield 'branch' => $this->branch;
        if ($this->unityVersion !== null) {
            yield 'unityVersion' => $this->unityVersion;
        }
        if ($this->isValid()) {
            $timestamp = FileSystem::changetime($this->getIndexFile());
            yield 'timestamp' => $timestamp;
            yield 'datetime' => date('d.m.y H:i:s', $timestamp);
            yield 'modifiedAt' => gmdate(DATE_ATOM, $timestamp);
        }
        if (isset($this->settings['productName'])) {
            yield 'name' => $this->settings['productName'];
        }
        if (isset($this->settings['companyName'])) {
            yield 'credits' => $this->settings['companyName'];
        }
        if (isset($this->settings['productVersion'])) {
            yield 'version' => $this->settings['productVersion'];
        }
    }
    
    public function isValid(): bool {
        return self::isPlayerDirectory($this->directory);
    }

    public static function isPlayerDirectory(string $directory): bool {
        $index = $directory . self::INDEX_FILE;
        return ! is_link($directory) && is_file($index) && ! is_link($index) && is_readable($index);
    }
    
    private function getIndexFile(): string {
        return $this->directory . self::INDEX_FILE;
    }
    
    private function getSettings($textContent): ?array {
        $match = [];
        if (preg_match('~"(Build/.+\.json)"~', $textContent, $match)) {
            $settingsFile = "/$match[1]";
        } else {
            $settingsFile = self::SETTINGS_FILE;
        }
        $file = $this->directory . $settingsFile;
        if (is_file($file) && str_starts_with((string) realpath($file), realpath($this->directory) . DIRECTORY_SEPARATOR)) {
            $this->unityVersion = '2019';
            return $this->parseSettings(file_get_contents($file));
        }
        if (preg_match('~var config = ({[^}]+})~', $textContent, $match)) {
            $this->unityVersion = '2020';
            return $this->parseSettings($match[1]);
        }
        if (preg_match('~document.querySelector\("#unity-canvas"\), ({[^}]+})~', $textContent, $match)) {
            $this->unityVersion = '2021';
            return $this->parseSettings($match[1]);
        }
        return null;
    }
    
    private function parseSettings($json): ?array {
        $json = trim($json);
        $json = str_replace('buildUrl + "', '"Build', $json);
        $json = str_replace('unityShowBanner', 'false', $json);
        $json = preg_replace('~^(\w+):~', '"$1":', $json);
        $json = preg_replace('~",\s+}~', '"}', $json);
        $json = preg_replace('~\s([a-zA-Z]+):\s~', ' "$1": ', $json);
        $json = preg_replace('~\s([a-zA-Z]+):\s~', ' "$1": ', $json);
        $json = preg_replace('~//.+~', '', $json);
        $json = preg_replace('~,\s+}$~', '}', $json);
        $settings = json_decode($json, true);
        return is_array($settings) ? $settings : null;
    }
    
    private function load(bool $includePlayer): void {
        $document = @DOMHelper::loadDocument($this->getIndexFile(), true);
        $this->settings = $this->getSettings($document->textContent);
        if ($includePlayer) {
            if ($this->settings === null) {
                throw new RuntimeException('Unable to determine settings from index.html');
            }
            $this->indexDocument = $document;
        }
    }
}
