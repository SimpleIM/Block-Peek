<?php

namespace simple\blockpeek\assetbundles\blockpeek;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;
use craft\web\View;

/**
 * The Block Peek script and styles for the control panel.
 */
class BlockPeekAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = '@simple/blockpeek/assetbundles/blockpeek/resources';
        $this->depends = [CpAsset::class];
        $this->js = ['block-peek.js'];
        $this->css = ['block-peek.css'];

        parent::init();
    }

    public function registerAssetFiles($view): void
    {
        parent::registerAssetFiles($view);

        if ($view instanceof View) {
            $view->registerTranslations('block-peek', [
                'Preview: {type}',
                'in {field}',
                'Show a preview of the {type} block',
                'Add a preview image for {type}',
                'Replace image',
                'Add an image',
                'Remove',
                'Use project image',
                'Remove the uploaded image and use the project image again?',
                'or paste an image ({shortcut})',
                'All previews',
                'This field only',
                'This image is only used in this field.',
                'Remove the preview image for {type}?',
                'Uploading…',
                'Upload a WebP, PNG or JPEG image.',
                'Couldn’t upload the image.',
                'Couldn’t remove the image.',
            ]);
        }
    }
}
