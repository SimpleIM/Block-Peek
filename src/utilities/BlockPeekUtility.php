<?php

namespace simple\blockpeek\utilities;

use Craft;
use craft\base\Utility;
use simple\blockpeek\assetbundles\blockpeek\BlockPeekAsset;
use simple\blockpeek\Plugin;

/**
 * Utilities → Block Peek: every Matrix block type, its preview image, and
 * where to upload, replace or remove images.
 */
class BlockPeekUtility extends Utility
{
    public static function displayName(): string
    {
        return Craft::t('block-peek', 'Block Peek');
    }

    public static function id(): string
    {
        return 'block-peek';
    }

    public static function icon(): ?string
    {
        return 'eye';
    }

    public static function contentHtml(): string
    {
        $plugin = Plugin::getInstance();
        $previews = $plugin->getPreviews();
        $view = Craft::$app->getView();
        $view->registerAssetBundle(BlockPeekAsset::class);

        $user = Craft::$app->getUser()->getIdentity();

        return $view->renderTemplate('block-peek/_utility.twig', [
            'settings' => $plugin->getSettings(),
            'storage' => $previews->getStorage(),
            'blockTypes' => $previews->getBlockTypes(),
            'fieldImages' => $previews->getFieldImages(),
            'unused' => $previews->getUnusedImages(),
            'fields' => $previews->getMatrixFields(),
            'previews' => $previews,
            'canManage' => $previews->canManageImages(),
            'canEditDescriptions' => $previews->canEditDescriptions(),
            'hasPermission' => $user && ($user->admin || $user->can($previews::PERMISSION)),
            'canEditSettings' => $user?->admin && Craft::$app->getConfig()->getGeneral()->allowAdminChanges,
        ]);
    }
}
