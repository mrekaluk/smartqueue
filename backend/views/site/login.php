<?php

/** @var yii\web\View $this */
/** @var yii\bootstrap5\ActiveForm $form */
/** @var \common\models\LoginForm $model */

use common\assets\LiquidAsset;
use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;

$this->title = 'เข้าสู่ระบบ · SmartQueue';
$logo = $this->assetManager->getPublishedUrl((new LiquidAsset())->sourcePath) . '/img/moph-logo.png';
?>
<div class="glass" style="width:min(420px,calc(100vw - 32px));padding:36px 32px">
    <div class="text-center mb-4">
        <img src="<?= $logo ?>" alt="กระทรวงสาธารณสุข" width="84" height="84">
        <h1 class="prompt mt-3 mb-1" style="font-size:28px;color:var(--green)">SmartQueue</h1>
        <p class="ink2 mb-0">ระบบเรียกคิวสำหรับเจ้าหน้าที่ · <?= Html::encode(Yii::$app->params['hospitalName']) ?></p>
    </div>
    <?php $form = ActiveForm::begin(['id' => 'login-form']); ?>
        <?= $form->field($model, 'username')->textInput(['autofocus' => true, 'placeholder' => 'ชื่อผู้ใช้'])->label('ชื่อผู้ใช้') ?>
        <?= $form->field($model, 'password')->passwordInput(['placeholder' => 'รหัสผ่าน'])->label('รหัสผ่าน') ?>
        <?= $form->field($model, 'rememberMe')->checkbox()->label('จดจำการเข้าสู่ระบบ') ?>
        <button type="submit" class="btn-sq c-teal w-100 mt-2" name="login-button">เข้าสู่ระบบ</button>
    <?php ActiveForm::end(); ?>
</div>
