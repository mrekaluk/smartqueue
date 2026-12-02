<?php

/** @var yii\web\View $this */
/** @var yii\data\ActiveDataProvider $provider */
/** @var string $entity */

use backend\controllers\admin\AuditController;
use yii\helpers\Html;
use yii\widgets\LinkPager;

$this->title = 'ประวัติการแก้ไข · ตั้งค่า';
$fmt = function ($v): string {
    if ($v === null || $v === '') return '∅';
    if (is_array($v)) return Html::encode(implode(' → ', array_map(fn($s) => is_array($s) ? ($s['label'] ?? json_encode($s, JSON_UNESCAPED_UNICODE)) : (string)$s, $v)));
    return Html::encode(mb_strimwidth((string)$v, 0, 80, '…'));
};
$tag = ['create' => 'on', 'update' => '', 'delete' => 'off', 'password' => 'warn'];
?>
<?= $this->render('../_head', ['icon' => 'clock-rotate-left', 'title' => 'ประวัติการแก้ไขตั้งค่า', 'action' => null]) ?>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px">
  <?= Html::a('ทั้งหมด', ['index'], ['class' => 'btn-sq mini ' . ($entity === '' ? 'c-sky' : 'ghost')]) ?>
  <?php foreach (AuditController::ENTITIES as $k => $label): ?>
    <?= Html::a($label, ['index', 'entity' => $k], ['class' => 'btn-sq mini ' . ($entity === $k ? 'c-sky' : 'ghost')]) ?>
  <?php endforeach ?>
</div>

<section class="glass admin-card">
  <table class="table admin-table">
    <thead><tr><th>เวลา</th><th>ผู้แก้ไข</th><th>รายการ</th><th>การเปลี่ยนแปลง</th></tr></thead>
    <tbody>
    <?php foreach ($provider->getModels() as $a): ?>
      <tr>
        <td class="text-nowrap"><small><?= Html::encode(substr($a->created_at, 0, 16)) ?></small></td>
        <td><?= Html::encode($a->user->username ?? '(ระบบ)') ?><br><small class="muted"><?= Html::encode($a->ip) ?></small></td>
        <td><span class="tag <?= $tag[$a->action] ?? '' ?>"><?= Html::encode($a->action) ?></span> <?= Html::encode($a->summary) ?></td>
        <td><small>
          <?php foreach (array_slice($a->changes ?? [], 0, 8, true) as $k => [$old, $new]): ?>
            <div><b><?= Html::encode($k) ?></b>: <?= $fmt($old) ?> → <?= $fmt($new) ?></div>
          <?php endforeach ?>
        </small></td>
      </tr>
    <?php endforeach ?>
    <?php if (!$provider->getCount()): ?><tr><td colspan="4" class="muted" style="padding:18px">ยังไม่มีประวัติ</td></tr><?php endif ?>
    </tbody>
  </table>
  <?= LinkPager::widget(['pagination' => $provider->pagination]) ?>
</section>
