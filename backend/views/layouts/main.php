<?php

/** @var yii\web\View $this */
/** @var string $content */

use backend\assets\AppAsset;
use common\assets\LiquidAsset;
use common\models\User;
use yii\helpers\Html;
use yii\helpers\Url;

AppAsset::register($this);
LiquidAsset::register($this);
$logo = $this->assetManager->getPublishedUrl((new LiquidAsset())->sourcePath) . '/img/moph-logo.png';
/** @var User|null $me */
$me = Yii::$app->user->identity;
$route = Yii::$app->controller->id;
$nav = [
    ['station', '📣', 'เรียกคิว', ['station/index']],
    ['slip', '🖨️', 'ใบนำทาง (ทดสอบ)', ['slip/index']],
];
?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="th" data-bs-theme="light">
<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php $this->registerCsrfMetaTags() ?>
    <title><?= Html::encode($this->title) ?></title>
    <?php $this->head() ?>
    <style>
    .shell{display:grid;grid-template-columns:240px 1fr;gap:20px;padding:20px;min-height:100vh}
    .side{padding:20px 14px;display:flex;flex-direction:column;gap:6px;position:sticky;top:20px;height:calc(100vh - 40px)}
    .side .brand{padding:0 6px 16px}
    .side a.nav-i{display:flex;gap:10px;align-items:center;padding:10px 14px;border-radius:14px;color:var(--ink);text-decoration:none;font-family:'Prompt';font-weight:500}
    .side a.nav-i:hover{background:rgba(255,255,255,.6)}
    .side a.nav-i.on{background:var(--glass-strong);box-shadow:0 6px 16px rgba(15,60,90,.08);color:var(--sky)}
    .side .soon{display:flex;gap:10px;padding:10px 14px;color:var(--muted);font-family:'Prompt'}
    .side .me{margin-top:auto;padding:12px;border-radius:16px;background:var(--glass-strong);font-size:14px}
    .side .me b{font-family:'Prompt';display:block}
    @media (max-width: 900px){.shell{grid-template-columns:1fr;padding:12px}.side{position:static;height:auto}}
    </style>
</head>
<body class="sq">
<?php $this->beginBody() ?>
<span class="pill conn">⚠️ กำลังเชื่อมต่อใหม่…</span>
<div class="shell">
    <aside class="glass side">
        <div class="brand"><img src="<?= $logo ?>" alt=""><div><b>SmartQueue</b><span>เจ้าหน้าที่</span></div></div>
        <?php foreach ($nav as [$id, $ic, $label, $url]): ?>
            <a class="nav-i <?= $route === $id ? 'on' : '' ?>" href="<?= Url::to($url) ?>"><span><?= $ic ?></span><?= $label ?></a>
        <?php endforeach ?>
        <span class="soon">📊 Dashboard <small>(เฟส 2)</small></span>
        <span class="soon">⚙️ ตั้งค่าจุดบริการ <small>(เฟส 2)</small></span>
        <?php if ($me): ?>
        <div class="me">
            <b><?= Html::encode($me->fullname ?: $me->username) ?></b>
            <span class="muted"><?= Html::encode(User::ROLES[$me->role] ?? $me->role) ?></span>
            <?= Html::beginForm(['/site/logout'], 'post', ['class' => 'mt-2']) ?>
                <button class="btn-sq ghost w-100" style="padding:6px 10px;font-size:14px">ออกจากระบบ</button>
            <?= Html::endForm() ?>
        </div>
        <?php endif ?>
    </aside>
    <main><?= $content ?></main>
</div>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage();
