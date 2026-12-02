<?php

/** @var yii\web\View $this */
/** @var backend\models\UserForm $model */

use common\models\User;
use common\rbac\Rbac;
use yii\bootstrap5\ActiveForm;
use yii\helpers\Html;

$isNew = $model->user->isNewRecord;
$this->title = ($isNew ? 'เพิ่มผู้ใช้' : 'แก้ไขผู้ใช้') . ' · ตั้งค่า';
$roleItems = [];
foreach (Rbac::ROLES as $r => [$perms, $children]) {
    $all = Yii::$app->authManager->getPermissionsByRole($r);
    $roleItems[$r] = User::ROLES[$r] . ' — ' . implode(', ', array_map(fn($p) => Rbac::PERMISSIONS[$p->name] ?? $p->name, $all));
}
?>
<?= $this->render('../_head', ['icon' => 'users', 'title' => $isNew ? 'เพิ่มผู้ใช้' : 'แก้ไขผู้ใช้ · ' . $model->user->username, 'action' => Html::a('<i class="fa-solid fa-arrow-left" aria-hidden="true"></i> กลับ', ['index'], ['class' => 'btn-sq ghost'])]) ?>

<section class="glass admin-card" style="max-width:760px">
  <?php $f = ActiveForm::begin(['options' => ['autocomplete' => 'off']]); ?>
  <div class="row">
    <div class="col-md-6"><?= $f->field($model, 'username')->textInput(['maxlength' => 32, 'autocomplete' => 'off']) ?></div>
    <div class="col-md-6"><?= $f->field($model, 'fullname')->textInput(['maxlength' => 100]) ?></div>
  </div>
  <?= $f->field($model, 'email')->input('email') ?>
  <?= $f->field($model, 'role')->radioList($roleItems, ['separator' => '<br>']) ?>
  <?= $f->field($model, 'active')->checkbox()->hint('ปิดแล้วเข้าสู่ระบบไม่ได้ทันที ประวัติการเรียกคิวยังอยู่') ?>
  <h3 style="font-size:17px;margin:18px 0 6px"><?= $isNew ? 'รหัสผ่าน' : 'ตั้งรหัสผ่านใหม่ (เว้นว่างถ้าไม่เปลี่ยน)' ?></h3>
  <div class="row">
    <div class="col-md-6"><?= $f->field($model, 'password')->passwordInput(['autocomplete' => 'new-password']) ?></div>
    <div class="col-md-6"><?= $f->field($model, 'password_repeat')->passwordInput(['autocomplete' => 'new-password']) ?></div>
  </div>
  <div style="display:flex;gap:10px;margin-top:12px">
    <button class="btn-sq c-teal"><?= $isNew ? 'เพิ่มผู้ใช้' : 'บันทึก' ?></button>
    <?= Html::a('ยกเลิก', ['index'], ['class' => 'btn-sq ghost']) ?>
  </div>
  <?php ActiveForm::end(); ?>
</section>
