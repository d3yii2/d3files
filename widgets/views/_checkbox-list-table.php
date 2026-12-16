<?php
declare(strict_types=1);

/**
 * Checkbox list of the model's files; posts the checked file ids as <FormName>[attachments][]
 * @var yii\web\View $this
 * @var array $fileList
 * @var yii\db\ActiveRecord $model
 * @var string $title
 * @var bool $hideTitle
 */

use yii\helpers\Html;

if ($model === null) {
    return;
}
$inputName = Html::getInputName($model, 'attachments') . '[]';
?>
<?php if (empty($hideTitle)) : ?>
    <label class="control-label"><b><?= Html::encode($title) ?></b></label>
<?php endif; ?>
<?php foreach ($fileList as $file) :
    $inputId = Html::getInputId($model, 'attachments') . '-' . $file['id']; ?>
    <div class="ckbox ckbox-theme">
        <?= Html::checkbox($inputName, false, ['value' => $file['id'], 'id' => $inputId]) ?>
        <?= Html::label(Html::encode($file['file_name']), $inputId) ?>
    </div>
<?php endforeach; ?>
