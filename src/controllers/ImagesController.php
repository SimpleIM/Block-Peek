<?php

namespace simple\blockpeek\controllers;

use Craft;
use craft\helpers\FileHelper;
use craft\web\Controller;
use craft\web\UploadedFile;
use simple\blockpeek\errors\PreviewException;
use simple\blockpeek\Plugin;
use simple\blockpeek\services\Previews;
use Throwable;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Serves, uploads and removes preview images, and saves block descriptions. Only signed-in control panel
 * users can see images; uploading and removing needs admin or the “Manage
 * preview images” permission.
 */
class ImagesController extends Controller
{
    /** Serve an image. The URL changes when the image does, so it's cached for good. */
    public function actionPreview(string $path): Response
    {
        $this->requirePermission('accessCp');
        $previews = Plugin::getInstance()->getPreviews();
        if (!Previews::isValidPath($path) || !isset($previews->getImages()[$path])) {
            throw new NotFoundHttpException('Preview image not found.');
        }

        $storage = $previews->getStorage();
        $mimeType = FileHelper::getMimeTypeByExtension($path);
        $this->response->getHeaders()
            ->set('Cache-Control', 'private, max-age=31536000, immutable')
            ->set('X-Content-Type-Options', 'nosniff');

        $local = $storage->localPath($path);
        if ($local !== null) {
            return $this->response->sendFile($local, basename($path), ['inline' => true, 'mimeType' => $mimeType]);
        }

        return $this->response->sendContentAsFile($storage->read($path), basename($path), [
            'inline' => true,
            'mimeType' => $mimeType,
        ]);
    }

    /**
     * Upload an image for a block type.
     *
     * Body params: `image` (file), `type` (entry type handle), and optionally
     * `field` (Matrix field handle) to use the image for that field only.
     * Or `target` as `{field}/{type}`.
     */
    public function actionUpload(): ?Response
    {
        $this->requirePostRequest();
        $previews = $this->requireManage();

        $file = UploadedFile::getInstanceByName('image');
        // `target` ("field/type") comes from the field-specific upload form
        $target = (string)$this->request->getBodyParam('target');
        if ($target !== '' && str_contains($target, '/')) {
            [$field, $type] = explode('/', $target, 2);
        } else {
            $type = (string)$this->request->getRequiredBodyParam('type');
            $field = $this->request->getBodyParam('field') ?: null;
        }

        if (!$file || $file->getHasError()) {
            return $this->fail(Craft::t('block-peek', 'Choose an image to upload.'));
        }

        try {
            $path = $previews->saveImage($file->tempName, $type, $field);
        } catch (PreviewException $e) {
            return $this->fail($e->getMessage());
        } catch (Throwable $e) {
            Craft::error("Block Peek couldn't save an image: {$e->getMessage()}", __METHOD__);
            Craft::$app->getErrorHandler()->logException($e);
            return $this->fail(Craft::t('block-peek', 'Couldn’t save the image.'));
        }

        return $this->done(Craft::t('block-peek', 'Preview image saved.'), ['path' => $path]);
    }

    /** Remove an image. Body param: `path`. */
    public function actionDelete(): ?Response
    {
        $this->requirePostRequest();
        $previews = $this->requireManage();

        $path = (string)$this->request->getRequiredBodyParam('path');
        $restores = $previews->restoresProjectImage($path);

        try {
            $previews->deleteImage($path);
        } catch (PreviewException $e) {
            return $this->fail($e->getMessage());
        } catch (Throwable $e) {
            Craft::error("Block Peek couldn't remove an image: {$e->getMessage()}", __METHOD__);
            Craft::$app->getErrorHandler()->logException($e);
            return $this->fail(Craft::t('block-peek', 'Couldn’t remove the image.'));
        }

        return $this->done($restores
            ? Craft::t('block-peek', 'Uploaded image removed. The project image is used again.')
            : Craft::t('block-peek', 'Preview image removed.'));
    }

    /**
     * Save a block type's description to its entry type (project config).
     * Body params: `entryTypeId`, `description`.
     */
    public function actionSaveDescription(): ?Response
    {
        $this->requirePostRequest();
        $this->requireAdmin(true);
        $previews = Plugin::getInstance()->getPreviews();

        try {
            $saved = $previews->saveDescription(
                (int)$this->request->getRequiredBodyParam('entryTypeId'),
                $this->request->getBodyParam('description'),
            );
        } catch (PreviewException $e) {
            return $this->fail($e->getMessage());
        }

        return $saved
            ? $this->done(Craft::t('block-peek', 'Description saved.'))
            : $this->fail(Craft::t('block-peek', 'Couldn’t save the description.'));
    }

    private function requireManage(): Previews
    {
        $previews = Plugin::getInstance()->getPreviews();
        $user = Craft::$app->getUser()->getIdentity();

        if (!$user || (!$user->admin && !$user->can(Previews::PERMISSION))) {
            throw new ForbiddenHttpException('You can’t manage preview images.');
        }

        $reason = $previews->getStorage()->notWritableReason();
        if ($reason !== null) {
            throw new ForbiddenHttpException($reason);
        }

        return $previews;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function done(string $message, array $data = []): ?Response
    {
        $previews = Plugin::getInstance()->getPreviews();
        $previews->reset();

        return $this->asSuccess($message, $data + ['config' => $previews->getJsConfig()]);
    }

    private function fail(string $message): ?Response
    {
        return $this->asFailure($message);
    }
}
