<?php

namespace simple\blockpeek;

use Craft;
use craft\base\Element;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\elements\Entry;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterElementHtmlAttributesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\helpers\Json;
use craft\services\UserPermissions;
use craft\services\Utilities;
use craft\web\View;
use simple\blockpeek\assetbundles\blockpeek\BlockPeekAsset;
use simple\blockpeek\models\Settings;
use simple\blockpeek\services\Previews;
use simple\blockpeek\utilities\BlockPeekUtility;
use Throwable;
use yii\base\Event;

/**
 * Block Peek: preview images for Matrix block types in the control panel.
 *
 * - Hover a block type in a Matrix field’s “New entry” menu to see what it looks like.
 * - Hover or click the eye button on a block (blocks and cards views) to see its preview.
 * - Upload, replace and remove images from a block, or from Utilities → Block Peek.
 *
 * @property-read Previews $previews
 * @method static Plugin getInstance()
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';
    public bool $hasCpSettings = true;

    /**
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        return [
            'components' => [
                'previews' => Previews::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        $request = Craft::$app->getRequest();
        if ($request->getIsConsoleRequest()) {
            $this->controllerNamespace = 'simple\\blockpeek\\console\\controllers';
        }

        Event::on(Utilities::class, Utilities::EVENT_REGISTER_UTILITIES, function(RegisterComponentTypesEvent $event) {
            $event->types[] = BlockPeekUtility::class;
        });

        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, function(RegisterUserPermissionsEvent $event) {
            $event->permissions[] = [
                'heading' => Craft::t('block-peek', 'Block Peek'),
                'permissions' => [
                    Previews::PERMISSION => [
                        'label' => Craft::t('block-peek', 'Manage preview images'),
                        'info' => Craft::t('block-peek', 'Upload, replace and remove Matrix block preview images.'),
                    ],
                ],
            ];
        });

        // Wait until Craft has finished initialising: the handlers use element
        // queries and the view, which shouldn't be touched while plugins load
        Craft::$app->onInit(function() use ($request) {
            if (!$request->getIsConsoleRequest() && $request->getIsCpRequest()) {
                $this->registerCpHandlers();
            }
        });
    }

    public function getPreviews(): Previews
    {
        /** @var Previews */
        return $this->get('previews');
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        $volumes = [];
        foreach (Craft::$app->getVolumes()->getAllVolumes() as $volume) {
            $volumes[] = ['label' => Craft::t('site', $volume->name), 'value' => $volume->handle];
        }

        return Craft::$app->getView()->renderTemplate('block-peek/_settings.twig', [
            'settings' => $this->getSettings(),
            'overrides' => array_keys(Craft::$app->getConfig()->getConfigFromFile('block-peek')),
            'volumes' => $volumes,
        ]);
    }

    public function afterSaveSettings(): void
    {
        parent::afterSaveSettings();
        $this->getPreviews()->reset();
    }

    private function registerCpHandlers(): void
    {
        // Tag nested entries with their block type, so cards can get an eye button too
        Event::on(Entry::class, Element::EVENT_REGISTER_HTML_ATTRIBUTES, function(RegisterElementHtmlAttributesEvent $event) {
            /** @var Entry $entry */
            $entry = $event->sender;
            if (!$entry->fieldId || !$this->getSettings()->enabled) {
                return;
            }
            try {
                $event->htmlAttributes['data-block-peek-type'] = $entry->getType()->handle;
            } catch (Throwable) {
                // An entry with a missing type: no preview
            }
        });

        Event::on(View::class, View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE, function() {
            if (!$this->getSettings()->enabled || Craft::$app->getUser()->getIsGuest()) {
                return;
            }

            try {
                $config = $this->getPreviews()->getJsConfig();
            } catch (Throwable $e) {
                // Never break the control panel over a preview
                Craft::error("Block Peek couldn't load: {$e->getMessage()}", __METHOD__);
                return;
            }

            $view = Craft::$app->getView();
            $view->registerAssetBundle(BlockPeekAsset::class);
            $view->registerJs('window.blockPeek = ' . Json::encode($config) . ';', View::POS_HEAD);
        });
    }
}
