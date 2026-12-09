<?php
declare(strict_types=1);

namespace d3yii2\d3files\components;

use d3system\exceptions\D3Exception;
use d3yii2\d3files\exceptions\D3FilesUserException;
use ReflectionClass;
use ReflectionException;
use Yii;
use yii\base\Exception;
use yii\base\InvalidArgumentException;
use yii\helpers\FileHelper;
use yii\helpers\VarDumper;
use yii\web\ForbiddenHttpException;
use yii\web\HttpException;
use yii\web\NotFoundHttpException;
use yii\web\UploadedFile;
use function dirname;
use function in_array;
use function is_array;
use function is_callable;

/**
 * Class FileHandler
 * @package d3yii2\d3files\components
 */
class FileHandler
{

    public const FILE_TYPES = '/(gif|pdf|dat|jpe?g|png|doc|docx|xls|xlsx|htm|txt|zip|csv)$/i';

    protected array $options = [];

    private string $uploadedFilePath = '·';

    /**
     * FileHandler constructor.
     * @param $options
     * @throws ReflectionException
     */
    public function __construct($options)
    {
        if (!isset($options['model_name'])) {
            throw new InvalidArgumentException(
                Yii::t('d3files', 'UploadHandler mandatory option module_name is not set')
            );
        }

        if (!isset($options['model_id'])) {
            throw new InvalidArgumentException(Yii::t('d3files', 'UploadHandler mandatory option model_id is not set'));
        }

        if (!isset($options['file_name'])) {
            throw new InvalidArgumentException(
                Yii::t('d3files', 'UploadHandler mandatory option file_name is not set')
            );
        }

        $this->options['upload_dir'] = self::getUploadDirPath($options['model_name']);
        $this->options['file_types'] = self::getAllowedFileTypes($options);
        $this->options['model_name'] = $options['model_name'];
        $this->options['model_id'] = $options['model_id'];
        $this->options['file_name'] = $options['file_name'];
        if (isset($options['file_path'])) {
            $this->options['file_path'] = $options['file_path'];
        }
    }

    /**
     * @throws ForbiddenHttpException
     * @throws ReflectionException
     */
    public function validateFileExtentsion(): void
    {
        $fileTypes = self::getAllowedFileTypes($this->options);

        $fileExtension = pathinfo($this->options['file_name'])['extension'];
        if ($fileTypes !== '*'
            && !preg_match($fileTypes, $fileExtension)) {
            throw new ForbiddenHttpException(Yii::t('d3files', 'Forbidden file type: {0}', [$fileExtension]));
        }
    }

    /**
     * get file upload path for model class
     * @param $model_name
     * @return string
     * @return string
     */
    public static function getUploadDirPath($model_name): string
    {
        $pos = strrpos($model_name, '\\');
        $modelShortName = $pos === false ? $model_name : substr($model_name, $pos + 1);

        $uploadDir = Yii::$app->getModule('d3files')->uploadDir ?? '.';
        if (is_callable($uploadDir)) {
            return $uploadDir($modelShortName, Yii::$app);
        }
        return $uploadDir
            . DIRECTORY_SEPARATOR . $modelShortName;
    }

    /**
     * @param array $options
     * @return string
     * @throws ReflectionException
     */
    protected static function getAllowedFileTypes(array $options = []): string
    {
        // Check for model defined attachment types first
        $model = new ReflectionClass($options['model_name']);
        $modelFileTypes = $model->getConstant('D3FILES_ALLOWED_EXT_REGEXP');
        if ($modelFileTypes) {
            return $modelFileTypes;
        }

        return ($options['file_types'] ?? Yii::$app->getModule('d3files')->fileTypes ?? '') ?: self::FILE_TYPES;
    }

    /**
     * copy posted file to upload directory
     * @return bool
     * @throws NotFoundHttpException
     * @throws Exception|ReflectionException
     */
    public function upload(): bool
    {
        $this->validateFileExtentsion();

        if (!isset($_FILES['upload_file'])) {
            throw new D3FilesUserException(Yii::t('d3files', 'upload_file is not set'));
        }

        $filePath = $this->getFilePath();
        $dir = dirname($filePath);
        FileHelper::createDirectory($dir);

        $errorCode = (int) (is_array($_FILES['upload_file']['error'])
            ? $_FILES['upload_file']['error'][0]
            : $_FILES['upload_file']['error']);

        if ($errorMsg = $this->getUploadError($errorCode)) {
            $userMsg = in_array($errorCode, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_PARTIAL, UPLOAD_ERR_NO_FILE], true)
                ? Yii::t('d3files', $errorMsg)
                : Yii::t('d3files', 'Unexpected upload error! Code: {0}', [$errorCode]);
            throw new HttpException(406, $userMsg);
        }

        $tmpName = is_array($_FILES['upload_file']['tmp_name'])
            ? $_FILES['upload_file']['tmp_name'][0]
            : $_FILES['upload_file']['tmp_name'];

        if (!move_uploaded_file($tmpName, $filePath)) {
            throw new D3FilesUserException(Yii::t('d3files', 'The uploaded file does not exist.'));
        }

        $this->uploadedFilePath = $filePath;

        return true;
    }

    /**
     * @param int $state
     * @return string|null
     */
    public function getUploadError(int $state): ?string
    {
        if ($state === UPLOAD_ERR_OK) {
            return null;
        }

        $errors = [
            // 0 => 'There is no error, the file uploaded with success',
            1 => 'The uploaded file exceeds the upload_max_filesize directive in php.ini',
            2 => 'The uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the HTML form',
            // Tricky! Can be user canceled, Network error, Webserver problem (Keep alive header?)
            3 => 'The uploaded file was only partially uploaded',
            4 => 'No file was uploaded',
            6 => 'Missing a temporary folder',
            7 => 'Failed to write file to disk.',
            8 => 'A PHP extension stopped the file upload.',
        ];

        return $errors[$state] ?? 'Unknown upload error';
    }

    /**
     * get file path for saving uploaded file
     * @return string
     */
    public function getFilePath(): string
    {
        if ($this->options['file_path'] ?? false) {
            return $this->options['file_path'];
        }
        return $this->options['upload_dir']
            . DIRECTORY_SEPARATOR
            . self::createSaveFileName(
                $this->options['model_id'],
                $this->options['file_name']
            );
    }

    /**
     * @return string
     */
    public function getUploadedFilePath(): string
    {
        return $this->uploadedFilePath;
    }

    /**
     * @param $d3files_id
     * @param $file_name
     * @return string
     */
    protected static function createSaveFileName($d3files_id, $file_name): string
    {
        return $d3files_id . '.' . pathinfo($file_name)['extension'];
    }

    /**
     * copy Yii2 UploadedFile
     * @param UploadedFile $uploadedFile
     * @return bool
     * @throws NotFoundHttpException
     * @throws Exception
     */
    public function uploadYii2UloadFile(UploadedFile $uploadedFile): bool
    {
        $filePath = $this->getFilePath();
        FileHelper::createDirectory(dirname($filePath));
        if (!$uploadedFile->saveAs($filePath)) {
            throw new D3FilesUserException(Yii::t('d3files', 'The uploaded file does not exist.'));
        }

        return true;
    }

    /**
     * save file. Alternative for method  upload()
     * @param $fileContent
     * @return bool
     * @throws Exception
     */
    public function save($fileContent): bool
    {
        $filePath = $this->getFilePath();
        FileHelper::createDirectory(dirname($filePath));

        if (file_put_contents($filePath, $fileContent) === false) {
            return false;
        }

        $this->uploadedFilePath = $filePath;
        return true;
    }

    /**
     * @param $new_id
     * @throws Exception|D3Exception
     */
    public function rename($new_id): void
    {
        FileHelper::createDirectory($this->options['upload_dir']);

        $newName = $this->options['upload_dir'] . DIRECTORY_SEPARATOR
            . self::createSaveFileName(
                $new_id,
                $this->options['file_name']
            );
        $oldName = $this->getFilePath();
        if (rename($oldName, $newName) === false) {
            throw new D3Exception('Cannot rename file from: ' . $oldName . ' to: ' . $newName);
        }
        $this->uploadedFilePath = $newName;
    }

    /**
     * @return bool
     */
    public function remove(): bool
    {
        $oldName = $this->options['upload_dir'] . DIRECTORY_SEPARATOR
            . self::createSaveFileName(
                $this->options['model_id'],
                $this->options['file_name']
            );

        return unlink($oldName);
    }

    /**
     * @throws D3FilesUserException
     */
    public function download(): void
    {
        $file_path = $this->getFilePath();

        if (!is_file($file_path)) {
            throw new D3FilesUserException(Yii::t('d3files', 'The requested file does not exist.'));
        }

        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $this->options['file_name'] . '"');
        header('Content-Transfer-Encoding: binary');
        header('Content-Length: ' . filesize($file_path));
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s T', filemtime($file_path)));
        readfile($file_path);
        exit;
    }

    /**
     * @throws NotFoundHttpException
     */
    public function open(): void
    {
        $file_path = $this->getFilePath();

        if (!is_file($file_path)) {
            Yii::error(
                'Neatrad ' . $file_path . PHP_EOL
                . '$this->options: ' . VarDumper::dumpAsString($this->options)
            );
            throw new NotFoundHttpException(Yii::t('d3files', 'The requested file does not exist.'));
        }
        $mimeType = FileHelper::getMimeTypeByExtension($this->options['file_name']);
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $mimeType);
        header('Content-Disposition: inline; filename="' . $this->options['file_name'] . '"');
        header('Content-Transfer-Encoding: binary');
        header('Content-Length: ' . filesize($file_path));
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s T', filemtime($file_path)));
        readfile($file_path);
        exit;
    }

    /**
     * @param $id
     */
    public function setModelId($id): void
    {
        $this->options['model_id'] = $id;
    }

    /**
     * @return int|null
     */
    public function getFileSize(): ?int
    {
        $file_path = $this->getFilePath();
        return filesize($file_path);
    }
}
