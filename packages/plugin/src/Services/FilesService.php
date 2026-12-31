<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Services;

use CraftCms\Cms\Asset\AssetsHelper;
use CraftCms\Cms\Asset\Data\Volume;
use CraftCms\Cms\Asset\Data\VolumeFolder;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Asset\Exceptions\AssetTransformException;
use CraftCms\Cms\Asset\Exceptions\UploadFailedException;
use CraftCms\Cms\Asset\Validation\AssetRules;
use CraftCms\Cms\Cms;
use CraftCms\Cms\Filesystem\Exceptions\FilesystemException;
use CraftCms\Cms\Filesystem\Exceptions\InvalidFsException;
use CraftCms\Cms\Filesystem\Exceptions\InvalidSubpathException;
use CraftCms\Cms\Shared\Exceptions\NotSupportedException;
use CraftCms\Cms\Support\Facades\Assets as AssetsFacade;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\Folders;
use CraftCms\Cms\Support\Facades\Volumes;
use CraftCms\Cms\Support\File;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Support\PHP;
use CraftCms\Cms\Support\Query;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Bundles\Fields\Validation\Helpers\FileUploadValidationHelper;
use Solspace\Freeform\Bundles\Form\Security\FormSecret;
use Solspace\Freeform\Events\Files\AfterUploadEvent;
use Solspace\Freeform\Events\Files\BeforeUploadEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\FieldExceptions\FileUploadException;
use Solspace\Freeform\Library\FileUploads\FileUploadHandlerInterface;
use Solspace\Freeform\Library\FileUploads\FileUploadResponse;
use Solspace\Freeform\Library\FileUploads\ImageUploadProcessor;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Solspace\Freeform\Library\Security\RemoteFileDownloader;
use Solspace\Freeform\Models\Eloquent\UnfinalizedFileRepository;
use Solspace\Freeform\Records\SoftUnfinalizedFileRecord;
use Solspace\Freeform\Records\UnfinalizedFileRecord;

use function CraftCms\Cms\craftAuth;

class FilesService extends BaseService implements FileUploadHandlerInterface
{
    public const CLEANUP_CACHE_KEY = 'freeform_file_cleanup_cache_key';
    public const CACHE_TTL = 3600; // 1 hour

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeUploadEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_UPLOAD = 'beforeUpload';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterUploadEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_UPLOAD = 'afterUpload';

    public static function getThumbnailUrl(Asset $asset, array $transform = ['width' => 150, 'height' => 150]): ?string
    {
        return self::getAssetUrl($asset, $transform);
    }

    public static function getAssetUrl(?Asset $asset, mixed $transform = null): ?string
    {
        if (!$asset || null === $transform || '' === $transform) {
            return $asset?->getUrl();
        }

        try {
            $url = $asset->transform($transform)->url;
        } catch (NotSupportedException) {
            $url = $asset->getUrl();
        } catch (AssetTransformException|FilesystemException $exception) {
            report($exception);

            return null;
        }

        return null !== $url ? Html::encodeSpaces($url) : null;
    }

    /**
     * Uploads a file and flags it as "unfinalized"
     * It will be finalized only after the form has been submitted fully
     * All unfinalized files will be deleted after a certain amount of time.
     *
     * @throws InvalidSubpathException|\Throwable
     */
    public function uploadFile(FileUploadField $field, Form $form): ?FileUploadResponse
    {
        if (!$field->getAssetSourceId()) {
            return null;
        }

        if ($form->isGraphQLPosted()) {
            return $this->uploadGraphQL($field, $form);
        }

        $posted = FileUploadValidationHelper::getPostedFiles($field->getHandle());
        if (!isset($posted['name']) || !\is_array($posted['name'])) {
            return null;
        }

        if (empty($posted['name'])) {
            return null;
        }

        $entries = array_filter(
            (new FileUploadValidationHelper($this))->normalizeFilesInput($posted),
            static fn (array $entry) => \UPLOAD_ERR_NO_FILE !== $entry['error'],
        );
        if (!$entries) {
            return null;
        }

        $sampleIndexes = [];
        if ($field->isSampleDataEnabled()) {
            $samples = new SampleFileService($this);
            foreach ($entries as $index => $entry) {
                if ($samples->isSampleUpload($field, $entry)) {
                    $sampleIndexes[$index] = true;
                }
            }
            if ($sampleIndexes && \count($sampleIndexes) === \count($entries)) {
                return new FileUploadResponse([]);
            }
        }

        $beforeUploadEvent = app(FreeformDispatcher::class)->dispatch(new BeforeUploadEvent($field));

        if (!$beforeUploadEvent->isValid) {
            return null;
        }

        $folder = $this->getFileUploadFolder($form, $field);

        $uploadedAssetIds = $errors = [];
        foreach (array_keys($entries) as $i) {
            if (isset($sampleIndexes[$i])) {
                continue;
            }
            $uploadedFile = $this->uploadedFileByName($field->getHandle()."[{$i}]");

            if (!$uploadedFile) {
                continue;
            }

            $asset = $this->saveUploadedFileToFolder($uploadedFile, $folder, $errors, $field);
            if ($asset) {
                $assetId = $asset->id;
                $this->markAssetUnfinalized($assetId, $field, FormSecret::get($form));

                $uploadedAssetIds[] = $assetId;
            }
        }

        $field->setValue($uploadedAssetIds);

        app(FreeformDispatcher::class)->dispatch(new AfterUploadEvent($field));

        return new FileUploadResponse($uploadedAssetIds, $errors);
    }

    public function uploadRepeaterFiles(RepeaterField $repeater, Form $form): array
    {
        $uploaded = [];
        foreach ($repeater->getPostedUploadFields() as $field) {
            $retained = $field->getValue();
            $response = $this->uploadFile($field, $form);
            if (!$response) {
                continue;
            }

            $ids = $response->getAssetIds();
            $field->setValue(array_values(array_unique([...$retained, ...$ids])));
            $repeater->updateUploadedFiles($field);
            if ($response->getErrors()) {
                $field->addErrors($response->getErrors());
                $repeater->addError(implode('. ', $response->getErrors()));

                throw new FileUploadException(implode('. ', $response->getErrors()));
            }

            $uploaded = [...$uploaded, ...$ids];
        }

        return $uploaded;
    }

    public function getTableCellUploadedFiles(string $tableHandle, int $rowIndex, int $columnIndex): array
    {
        if (!isset($_FILES[$tableHandle])) {
            return [];
        }

        $name = $_FILES[$tableHandle]['name'][$rowIndex][$columnIndex] ?? null;
        if (null === $name || '' === $name || [] === $name) {
            return [];
        }

        $uploadedFiles = [];
        if (\is_array($name)) {
            foreach (array_keys($name) as $fileIndex) {
                $uploadedFile = $this->uploadedFileByName(
                    "{$tableHandle}[{$rowIndex}][{$columnIndex}][{$fileIndex}]"
                );

                if ($uploadedFile) {
                    $uploadedFiles[] = $uploadedFile;
                }
            }
        } else {
            $uploadedFile = $this->uploadedFileByName(
                "{$tableHandle}[{$rowIndex}][{$columnIndex}]"
            );
            if ($uploadedFile) {
                $uploadedFiles[] = $uploadedFile;
            }
        }

        return $uploadedFiles;
    }

    public function uploadTableCellFile(
        UploadedFile $uploadedFile,
        Form $form,
        int $assetSourceId,
        ?string $uploadLocation,
        bool $advancedTwig = false,
    ): FileUploadResponse {
        try {
            $folder = $this->getFolderBySourceAndPath($assetSourceId, $uploadLocation, $form, $advancedTwig);
            if (!$folder) {
                return new FileUploadResponse(null, []);
            }

            $errors = [];
            $asset = $this->saveUploadedFileToFolder($uploadedFile, $folder, $errors);
            if (!$asset) {
                return new FileUploadResponse(null, $errors);
            }

            $this->markAssetUnfinalized($asset->id);

            return new FileUploadResponse([$asset->id]);
        } catch (\Throwable $e) {
            return new FileUploadResponse(null, [$e->getMessage()]);
        }
    }

    /**
     * Uploads a base64 encoded file and flags it as "unfinalized"
     * It will be finalized only after the form has been submitted fully
     * All unfinalized files will be deleted after a certain amount of time.
     *
     * @throws InvalidSubpathException
     * @throws Exception
     * @throws GuzzleException|\Throwable
     */
    public function uploadGraphQL(FileUploadField $field, Form $form): ?FileUploadResponse
    {
        $errors = [];
        $uploadedAssetIds = [];

        $handle = $field->getHandle();
        $arguments = $form->getGraphQLArguments();
        if (!$arguments || !isset($arguments[$handle])) {
            return null;
        }

        if (\count($arguments[$handle]) > $field->getFileCount()) {
            return new FileUploadResponse(null, [
                Freeform::t('Tried uploading {count} files. Maximum {max} files allowed.', [
                    'count' => \count($arguments[$handle]),
                    'max' => $field->getFileCount(),
                ]),
            ]);
        }

        $beforeUploadEvent = app(FreeformDispatcher::class)->dispatch(new BeforeUploadEvent($field));
        if (!$beforeUploadEvent->isValid) {
            return null;
        }

        $folder = $this->getFileUploadFolder($form, $field);
        $validExtensions = array_map('strtolower', $this->getValidExtensions($field));
        $remoteFileDownloader = new RemoteFileDownloader();

        foreach ($arguments[$handle] as $fileUpload) {
            $asset = null;
            $response = null;
            $filename = null;
            $tempPath = null;

            try {
                if (!empty($fileUpload['fileData'])) {
                    if (empty($fileUpload['filename'])) {
                        throw new \InvalidArgumentException(Freeform::t('Invalid file data provided'));
                    }

                    $sourceFilename = $fileUpload['filename'];
                } elseif (!empty($fileUpload['url'])) {
                    $url = $fileUpload['url'];

                    if (empty($fileUpload['filename'])) {
                        $path = parse_url($url, \PHP_URL_PATH);
                        $sourceFilename = pathinfo((string) $path, \PATHINFO_BASENAME);
                    } else {
                        $sourceFilename = $fileUpload['filename'];
                    }
                } else {
                    continue;
                }

                $extension = pathinfo($sourceFilename, \PATHINFO_EXTENSION);
                if (!\in_array(strtolower($extension), $validExtensions, true)) {
                    throw new \InvalidArgumentException(
                        Freeform::t(
                            "'{extension}' is not an allowed file extension",
                            ['extension' => $extension]
                        )
                    );
                }

                $filename = AssetsHelper::prepareAssetName($sourceFilename);
                $extension = pathinfo($filename, \PATHINFO_EXTENSION);
                if (!\in_array(strtolower($extension), $validExtensions, true)) {
                    throw new \InvalidArgumentException(
                        Freeform::t(
                            "'{extension}' is not an allowed file extension",
                            ['extension' => $extension]
                        )
                    );
                }

                if (!empty($fileUpload['fileData'])) {
                    $tempPath = $this->moveToBase64FileTempFolder($fileUpload, $extension, $field->getMaxFileSizeBytes());
                } else {
                    $tempPath = AssetsHelper::tempFilePath($extension);
                    $remoteFileDownloader->download(
                        $url,
                        $tempPath,
                        $field->getMaxFileSizeBytes(),
                    );
                }

                $originalPath = $tempPath;

                try {
                    [$tempPath, $filename] = $this->preparePhoto($tempPath, $filename, $field);
                } finally {
                    if ($originalPath !== $tempPath && is_file($originalPath)) {
                        @unlink($originalPath);
                    }
                }

                $asset = new Asset();
                $asset->kind = AssetsHelper::getFileKindByExtension($filename);
                $asset->tempFilePath = $tempPath;
                $asset->filename = $filename;
                $asset->ruleset->useScenario(AssetRules::SCENARIO_CREATE);
                $asset->newFolderId = $folder->id;
                $asset->setVolumeId($folder->volumeId);
                $asset->avoidFilenameConflicts = true;
                $asset->uploaderId = craftAuth()->id();

                $response = Elements::saveElement($asset);
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            } finally {
                if ($tempPath && is_file($tempPath)) {
                    @unlink($tempPath);
                }
            }

            if ($response) {
                $assetId = $asset->id;
                $this->markAssetUnfinalized($assetId, $field, FormSecret::get($form));

                $uploadedAssetIds[] = $assetId;
            } elseif ($asset) {
                $errors = array_merge($errors, $asset->errors()->all());
            }
        }

        $field->setValue($uploadedAssetIds);

        app(FreeformDispatcher::class)->dispatch(new AfterUploadEvent($field));

        return new FileUploadResponse($uploadedAssetIds, $errors);
    }

    public function extractBase64String(array $fileUpload): ?array
    {
        $fileDataString = $fileUpload['fileData'] ?? null;

        if (\is_string($fileDataString) && preg_match('/^data:((?<type>[a-z0-9]+\/[a-z0-9\+\.\-]+);)?base64,(?<data>.+)$/isD', $fileDataString, $matches)) {
            return $matches;
        }

        return null;
    }

    /**
     * @throws InvalidSubpathException
     */
    public function getFileUploadFolder(Form $form, FileUploadInterface $field): ?VolumeFolder
    {
        return $this->getFolderBySourceAndPath(
            $field->getAssetSourceId(),
            $field->getDefaultUploadLocation(),
            $form,
            $field instanceof FileUploadField && $field->allowsAdvancedUploadLocationTwig(),
        );
    }

    public function getFolderBySourceAndPath(?int $assetSourceId, ?string $uploadLocation, Form $form, bool $advancedTwig = false): ?VolumeFolder
    {
        if (!$assetSourceId) {
            return null;
        }

        if (!$uploadLocation) {
            return Folders::getRootFolderByVolumeId($assetSourceId);
        }

        return $this->getFolder($assetSourceId, $uploadLocation, $form, $advancedTwig);
    }

    /**
     * @throws Exception
     */
    public function moveToBase64FileTempFolder(array $fileUpload, string $extension, ?int $maxBytes = null): string
    {
        $matches = $this->extractBase64String($fileUpload);

        $fileData = $this->decodeBase64Upload($matches['data'] ?? '', $maxBytes);

        $tempPath = AssetsHelper::tempFilePath($extension);

        if (\strlen($fileData) !== @file_put_contents($tempPath, $fileData)) {
            if (is_file($tempPath)) {
                unlink($tempPath);
            }

            throw new \RuntimeException(Freeform::t('Could not write the uploaded file.'));
        }

        return $tempPath;
    }

    public function decodeBase64Upload(string $encoded, ?int $maxBytes = null): string
    {
        if (null !== $maxBytes) {
            $encodedLimit = (int) ceil($maxBytes / 3) * 4;
            if (\strlen($encoded) > $encodedLimit) {
                $encoded = str_replace([' ', "\t", "\r", "\n"], '', $encoded);
            }
            if (\strlen($encoded) > $encodedLimit) {
                throw new \InvalidArgumentException(Freeform::t('File exceeds the maximum upload size of {maxFileSize}KB.', [
                    'maxFileSize' => $maxBytes / 1024,
                ]));
            }
        }

        $data = base64_decode($encoded, true);
        if (false === $data || '' === $data) {
            throw new \InvalidArgumentException(Freeform::t('Invalid file data provided'));
        }
        if (null !== $maxBytes && \strlen($data) > $maxBytes) {
            throw new \InvalidArgumentException(Freeform::t('File exceeds the maximum upload size of {maxFileSize}KB.', [
                'maxFileSize' => $maxBytes / 1024,
            ]));
        }

        return $data;
    }

    /**
     * @throws \Throwable
     * @throws InvalidSubpathException
     */
    public function uploadDragAndDropFile(FileDragAndDropField $field, Form $form): ?Asset
    {
        if (!$field->getAssetSourceId()) {
            return null;
        }

        $file = FileUploadValidationHelper::getPostedFiles($field->getHandle());
        if (!isset($file['name']) || !\is_string($file['name'])) {
            return null;
        }

        // Upload restrictions must hold even when page or conditional validation is skipped.
        if ((new SampleFileService($this))->isSampleUpload($field, $file)) {
            $field->addError(Freeform::t('Sample files are ignored on submission.'));

            return null;
        }
        $validationHelper = new FileUploadValidationHelper($this);
        $validationHelper->validateFileEntry(
            $file,
            $this->getValidExtensions($field),
            $field->getMaxFileSizeKB(),
            static fn (string $message) => $field->addError($message),
        );

        if (!$field->isValid() || \UPLOAD_ERR_OK !== (int) ($file['error'] ?? \UPLOAD_ERR_NO_FILE)) {
            return null;
        }

        $beforeUploadEvent = app(FreeformDispatcher::class)->dispatch(new BeforeUploadEvent($field));

        if (!$beforeUploadEvent->isValid) {
            return null;
        }

        $folder = $this->getFileUploadFolder($form, $field);

        $errors = [];
        $uploadedFile = $this->uploadedFileByName($field->getHandle());
        if (!$uploadedFile) {
            return null;
        }

        $asset = null;

        try {
            $asset = $this->saveUploadedFileToFolder($uploadedFile, $folder, $errors, $field);
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        }

        if ($asset) {
            $assetId = $asset->id;
            $formToken = FormSecret::get($form);

            $this->markAssetUnfinalized($assetId, $field, $formToken);
        }

        if (\count($errors)) {
            $field->addErrors($errors);
        }

        app(FreeformDispatcher::class)->dispatch(new AfterUploadEvent($field));

        return $asset;
    }

    public function _volumeIdBySourceKey(string $sourceKey)
    {
        $parts = explode(':', $sourceKey, 2);

        if (2 !== \count($parts)) {
            return null;
        }

        /** @var null|Volume $volume */
        $volume = Volumes::getVolumeByUid($parts[1]);

        return $volume ? $volume->id : null;
    }

    /**
     * Stores the unfinalized assetId in the database
     * So that it can be deleted later if the form hasn't been finalized.
     *
     * @param mixed $assetId
     */
    public function markAssetUnfinalized($assetId, ?FileUploadField $field = null, ?string $formToken = null): void
    {
        $soft = UnfinalizedFileRecord::softAvailable();
        $record = $soft ? new SoftUnfinalizedFileRecord() : new UnfinalizedFileRecord();
        $record->assetId = $assetId;
        $record->fieldHandle = $field?->getHandle();
        $record->formToken = $formToken;
        if ($soft) {
            $record->save(false);
        } elseif (UnfinalizedFileRepository::isAvailable()) {
            $row = (new UnfinalizedFileRepository())->createRow([
                'assetId' => (int) $record->assetId,
                'fieldHandle' => $record->fieldHandle,
                'formToken' => $record->formToken,
            ]);
            UnfinalizedFileRecord::hydrateFromRow($record, $row);
        } else {
            $record->save(false);
        }
    }

    public function countUnfinalizedAssets(): int
    {
        if (!Schema::hasTable('freeform_unfinalized_files')) {
            return 0;
        }

        return (int) DB::table('freeform_unfinalized_files')->count();
    }

    /**
     * Removes unfinalized assets older than the specified age, or of any age when explicitly requested.
     */
    public function cleanUpUnfinalizedAssets(?int $ageInMinutes, bool $all = false): int
    {
        if (!Schema::hasTable('freeform_unfinalized_files')) {
            return 0;
        }

        if (!$all && (null === $ageInMinutes || $ageInMinutes <= 0)) {
            return 0;
        }

        $lock = Cache::lock(self::CLEANUP_CACHE_KEY, 30);
        if (!$lock->get()) {
            return 0;
        }

        $deletedAssets = 0;

        try {
            $query = DB::table('freeform_unfinalized_files');
            if (!$all) {
                $date = new \DateTimeImmutable("-{$ageInMinutes} minutes", new \DateTimeZone('UTC'));
                $query->where('dateCreated', '<', Query::prepareDateForDb($date));
            }

            $assetIds = $query->pluck('assetId')->all();

            foreach ($assetIds as $assetId) {
                try {
                    $isDeleted = Elements::deleteElementById($assetId, Asset::class, hardDelete: true);

                    DB::table('freeform_unfinalized_files')
                        ->where('assetId', $assetId)
                        ->delete()
                    ;

                    if ($isDeleted) {
                        ++$deletedAssets;
                    }
                } catch (\Exception) {
                }
            }
        } finally {
            $lock->release();
        }

        return $deletedAssets;
    }

    /**
     * Get a serializable array of asset sources containing
     * their ID, name and type.
     */
    public function getAssetSources(): array
    {
        $volumes = Volumes::getAllVolumes()->all();
        $assetSources = [];
        foreach ($volumes as $source) {
            $assetSources[] = [
                'id' => (int) $source->id,
                'name' => $source->name,
                'type' => 'volume',
            ];
        }

        return $assetSources;
    }

    public function getAssetUrlsFromIds(array $ids): array
    {
        $urls = [];
        foreach ($ids as $id) {
            if ($id && is_numeric($id)) {
                $asset = AssetsFacade::getAssetById($id);
                if ($asset) {
                    $urls[] = $asset->getUrl();
                }
            }
        }

        return $urls;
    }

    public function getAssetMetadataFromIds(array $ids): array
    {
        $metadata = [];
        foreach ($ids as $id) {
            if ($id && is_numeric($id)) {
                $asset = AssetsFacade::getAssetById($id);
                if ($asset) {
                    $data = [
                        'id' => $asset->id,
                        'filename' => $asset->filename,
                        'url' => $asset->getUrl(),
                        'size' => $asset->size,
                        'kind' => $asset->kind,
                    ];

                    if ('image' === $asset->kind) {
                        $data['dimensions'] = [
                            'width' => $asset->width,
                            'height' => $asset->height,
                        ];
                    }

                    $metadata[] = $data;
                }
            }
        }

        return $metadata;
    }

    /**
     * Get a key-value list of asset sources, indexed by ID.
     */
    public function getAssetSourceList(): array
    {
        $volumes = Volumes::getAllVolumes()->all();
        $assetSources = [];
        foreach ($volumes as $source) {
            $assetSources[(int) $source->id] = $source->name;
        }

        return $assetSources;
    }

    /**
     * Returns an array of all file kinds
     * [type => [ext, ext,.]
     * I.e. ["image" => ["gif", "png", "jpg", "jpeg",.]].
     */
    public function getFileKinds(): array
    {
        $fileKinds = AssetsHelper::getAllowedFileKinds();

        return array_map(
            static fn ($extensions) => $extensions['extensions'],
            $fileKinds
        );
    }

    /**
     * Returns an array of all valid file extensions for this field.
     */
    public function getValidExtensions(FileUploadField $field): array
    {
        $allFileKinds = $this->getFileKinds();
        $selectedFileKinds = $field->getFileKinds();

        $allowedExtensions = [];
        if ($selectedFileKinds) {
            foreach ($selectedFileKinds as $kind) {
                if (isset($allFileKinds[$kind])) {
                    $allowedExtensions = array_merge($allowedExtensions, $allFileKinds[$kind]);
                }
            }
        } else {
            $allowedExtensions = Cms::config()->assets->allowedFileExtensions;
        }

        // HEIC is accepted only as input for conversion to an already allowed JPEG output.
        // It is never added to Craft's global allowed extensions or stored as an original.
        $allowedExtensions = array_map('strtolower', $allowedExtensions);
        if ($field->isOptimizeImages() && array_intersect(['jpg', 'jpeg'], $allowedExtensions)
            && (!$selectedFileKinds || \in_array('image', $selectedFileKinds, true))) {
            $allowedExtensions = array_merge($allowedExtensions, ['heic', 'heif']);
        }

        return array_values(array_unique($allowedExtensions));
    }

    /** Immediate preview for the newly uploaded optimized photo, including private volumes. */
    public function getOptimizedPhotoPreview(Asset $asset, FileUploadField $field): ?string
    {
        if (!$field->isOptimizeImages() || !\in_array(strtolower($asset->getExtension()), ['jpg', 'jpeg'], true)) {
            return null;
        }
        $source = $preview = null;

        try {
            $source = $asset->getCopyOfFile();
            [$preview] = (new ImageUploadProcessor())->process($source, $asset->getFilename(), 320, 75, 65536);

            return 'data:image/jpeg;base64,'.base64_encode(file_get_contents($preview));
        } catch (\Throwable) {
            // A preview failure must not turn an already saved upload into an error.
            return null;
        } finally {
            foreach (array_unique(array_filter([$source, $preview])) as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * Illuminate/Symfony upload from {@see request()->file()},
     * not craft\web\UploadedFile (Filesystem\Data\UploadedFile is disk/session-based).
     */
    private function uploadedFileByName(string $name): ?UploadedFile
    {
        $key = preg_replace_callback('/\[(.*?)\]/', static fn (array $m): string => '' === $m[1] ? '' : '.'.$m[1], $name);
        $key = trim(str_replace('..', '.', (string) $key), '.');
        $file = request()->file($key);

        return $file instanceof UploadedFile && $file->isValid() ? $file : null;
    }

    private function saveUploadedFileToFolder(
        UploadedFile $uploadedFile,
        VolumeFolder $folder,
        array &$errors,
        ?FileUploadField $field = null,
    ): ?Asset {
        $asset = null;
        $tempPath = null;
        $processedPath = null;

        try {
            $filename = AssetsHelper::prepareAssetName($uploadedFile->getClientOriginalName());
            $asset = new Asset();

            try {
                $source = $uploadedFile->getRealPath() ?: $uploadedFile->getPathname();
                $extension = pathinfo($filename, \PATHINFO_EXTENSION);
                $tempPath = AssetsHelper::tempFilePath($extension ?: 'bin');
                if (!$source || !@copy($source, $tempPath)) {
                    throw new UploadFailedException(0);
                }
            } catch (UploadFailedException $e) {
                throw $e;
            } catch (\Throwable $e) {
                throw new UploadFailedException(0, null, $e);
            }

            [$processedPath, $filename] = $this->preparePhoto($tempPath, $filename, $field);
            $asset->kind = AssetsHelper::getFileKindByExtension($filename);
            $asset->tempFilePath = $processedPath;
            $asset->filename = $filename;
            $asset->ruleset->useScenario(AssetRules::SCENARIO_CREATE);
            $asset->setVolumeId($folder->volumeId);
            $asset->newFolderId = $folder->id;
            $asset->avoidFilenameConflicts = true;
            $asset->uploaderId = craftAuth()->id();

            $saved = Elements::saveElement($asset);
            if ($saved) {
                return $asset;
            }
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        } finally {
            foreach (array_unique(array_filter([$tempPath, $processedPath])) as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }

        if ($asset) {
            $errors = array_merge($errors, $asset->errors()->all());
        }

        return null;
    }

    private function preparePhoto(string $path, string $filename, ?FileUploadField $field): array
    {
        if (!$field || !$field->isOptimizeImages() || !ImageUploadProcessor::handles($filename)) {
            return [$path, $filename];
        }

        $allowed = $this->getValidExtensions($field);
        if (!array_intersect(['jpg', 'jpeg'], $allowed)) {
            throw new \RuntimeException(Freeform::t('Photo optimization requires JPEG uploads to be allowed.'));
        }
        $sourceBytes = filesize($path);
        $craftLimit = PHP::sizeToBytes(Cms::config()->assets->maxUploadFileSize);
        if (!$sourceBytes || $sourceBytes > min($field->getMaxFileSizeBytes(), $craftLimit)) {
            throw new \RuntimeException(Freeform::t('The original file exceeds the maximum upload size.'));
        }

        try {
            [$processedPath, $processedName] = (new ImageUploadProcessor())->process(
                $path,
                $filename,
                $field->getImageMaxDimension(),
                $field->getImageQuality(),
                min($field->getImageMaxSizeKB() * 1024, $field->getMaxFileSizeBytes(), $craftLimit),
            );
            if (!\in_array('jpg', $allowed, true)) {
                $processedName = pathinfo($processedName, \PATHINFO_FILENAME).'.jpeg';
            }

            return [$processedPath, $processedName];
        } catch (\RuntimeException $exception) {
            throw new \RuntimeException(Freeform::t($exception->getMessage()), 0, $exception);
        }
    }

    private function getFolder($volumeId, string $subpath, Form $form, bool $advancedTwig): ?VolumeFolder
    {
        $rootFolder = Folders::getRootFolderByVolumeId((int) $volumeId);
        if (null === $volumeId || null === $rootFolder) {
            throw new InvalidFsException();
        }

        $subpath = trim($subpath, '/');
        if ('' === $subpath) {
            return $rootFolder;
        }

        try {
            $renderedSubpath = UploadLocationTwig::render($subpath, $form, $advancedTwig);
        } catch (\Throwable $e) {
            throw new InvalidSubpathException($subpath, '', 0, $e);
        }

        if (
            '' === $renderedSubpath
            || trim($renderedSubpath, '/') != $renderedSubpath
            || str_contains($renderedSubpath, '//')
        ) {
            throw new InvalidSubpathException($subpath);
        }

        $segments = explode('/', $renderedSubpath);
        foreach ($segments as &$segment) {
            $segment = File::sanitizeFilename($segment, [
                'asciiOnly' => Cms::config()->assets->convertFilenamesToAscii,
            ]);
        }

        unset($segment);
        $subpath = implode('/', $segments);

        $folder = Folders::findFolder([
            'volumeId' => $volumeId,
            'path' => $subpath.'/',
        ]);

        // Ensure that the folder exists
        if (!$folder) {
            $volume = Volumes::getVolumeById($volumeId);
            $folder = Folders::ensureFolderByFullPathAndVolume($subpath, $volume);
        }

        return $folder;
    }
}
