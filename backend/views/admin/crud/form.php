<?php

/** @var yii\web\View $this */
/** @var backend\components\CrudController $c */
/** @var yii\db\ActiveRecord $model */

use yii\bootstrap5\ActiveForm;
use yii\helpers\Html;

$isNew = $model->isNewRecord;
$this->title = ($isNew ? 'เพิ่ม' : 'แก้ไข') . $c->noun . ' · ตั้งค่า';
?>
<?= $this->render('@backend/views/admin/_head', ['icon' => $c->icon, 'title' => ($isNew ? 'เพิ่ม' : 'แก้ไข') . $c->noun . ($isNew ? '' : ' · ' . $c->label($model)),
    'action' => Html::a('<i class="fa-solid fa-arrow-left" aria-hidden="true"></i> กลับ', ['index'], ['class' => 'btn-sq ghost'])]) ?>

<section class="glass admin-card" style="max-width:760px">
  <?php $f = ActiveForm::begin(); ?>
  <?php foreach ($c->fields() as $attr => $o):
      $label = $o['label'] ?? $model->getAttributeLabel($attr);
      $field = $f->field($model, $attr)->label($label);
      if (!empty($o['hint'])) { $field->hint($o['hint']); }
      switch ($o['type'] ?? 'text') {
          case 'textarea': echo $field->textarea(['rows' => $o['rows'] ?? 3, 'maxlength' => $o['maxlength'] ?? null]); break;
          case 'select': echo $field->dropDownList($o['items'], ['prompt' => $o['prompt'] ?? null]); break;
          case 'checkbox': echo $field->checkbox(['label' => $label]); break;
          case 'color': echo $field->input('color', ['class' => 'form-control form-control-color', 'style' => 'width:90px']); break;
          case 'number': echo $field->input('number', ['min' => $o['min'] ?? null]); break;
          case 'readonly': echo $field->textInput(['readonly' => true]); break;
          default: echo $field->textInput(['maxlength' => $o['maxlength'] ?? true, 'placeholder' => $o['placeholder'] ?? null,
              'style' => !empty($o['upper']) ? 'text-transform:uppercase' : null]);
      }
  endforeach ?>
  <div style="display:flex;gap:10px;margin-top:18px">
    <button class="btn-sq c-teal"><?= $isNew ? 'เพิ่ม' : 'บันทึก' ?></button>
    <?= Html::a('ยกเลิก', ['index'], ['class' => 'btn-sq ghost']) ?>
  </div>
  <?php ActiveForm::end(); ?>
</section>
