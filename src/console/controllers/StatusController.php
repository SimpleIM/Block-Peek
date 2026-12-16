<?php

namespace simple\blockpeek\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use craft\helpers\Json;
use simple\blockpeek\Plugin;
use yii\console\ExitCode;

/**
 * Shows which Matrix block types have a preview image.
 */
class StatusController extends Controller
{
    public $defaultAction = 'index';

    /** Print the result as JSON (for scripts and the Figma skill). */
    public bool $json = false;

    /** Exit with an error if any block type is missing an image (for CI). */
    public bool $strict = false;

    public function options($actionID): array
    {
        return [...parent::options($actionID), 'json', 'strict'];
    }

    /**
     * Lists every Matrix block type and its preview image.
     *
     *     craft block-peek/status
     *     craft block-peek/status --json
     *     craft block-peek/status --strict
     */
    public function actionIndex(): int
    {
        $previews = Plugin::getInstance()->getPreviews();
        $types = $previews->getBlockTypes();
        $fieldImages = $previews->getFieldImages();
        $unused = $previews->getUnusedImages();
        $missing = array_filter($types, fn(array $type) => $type['image'] === null);

        if ($this->json) {
            $this->stdout(Json::encode([
                'storage' => $previews->getStorage()->describe(),
                'blockTypes' => array_values(array_map(fn(array $type) => [
                    'handle' => $type['handle'],
                    'name' => $type['name'],
                    'image' => $type['image']['path'] ?? null,
                    'expected' => "{$type['handle']}.webp",
                    'fields' => array_keys($type['fields']),
                ], $types)),
                'fieldImages' => array_keys($fieldImages),
                'unused' => $unused,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        } else {
            $this->stdout('Images: ' . $previews->getStorage()->describe() . PHP_EOL . PHP_EOL, Console::FG_GREY);

            $rows = array_map(fn(array $type) => [
                $type['image'] ? '✓' : '✗',
                $type['name'],
                $type['handle'],
                $type['image']['path'] ?? "missing: {$type['handle']}.webp",
                implode(', ', array_keys($type['fields'])),
            ], array_values($types));
            $this->table(['', 'Block type', 'Handle', 'Image', 'Fields'], $rows);

            if ($fieldImages) {
                $this->stdout(PHP_EOL . 'Field-specific images:' . PHP_EOL);
                foreach ($fieldImages as $path => $info) {
                    $this->stdout("  $path  ({$info['typeName']} in {$info['fieldName']})" . PHP_EOL);
                }
            }

            if ($unused) {
                $this->stdout(PHP_EOL . 'Not used by any block type:' . PHP_EOL, Console::FG_YELLOW);
                foreach ($unused as $path) {
                    $this->stdout("  $path" . PHP_EOL, Console::FG_YELLOW);
                }
            }

            $this->stdout(PHP_EOL . sprintf('%d of %d block types have a preview.', count($types) - count($missing), count($types)) . PHP_EOL);
        }

        return $this->strict && $missing ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
    }
}
