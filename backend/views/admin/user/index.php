<?php

/** @var yii\web\View $this */
/** @var common\models\User[] $users */
/** @var array<int,?string> $roles */
/** @var string $filter */

use common\models\User;
use common\rbac\Rbac;
use yii\helpers\Html;

$this->title = 'ผู้ใช้และสิทธิ์ · ตั้งค่า';
$auth = Yii::$app->authManager;
?>
<?= $this->render('../_head', ['icon' => 'users', 'title' => 'ผู้ใช้และสิทธิ์', 'action' => Html::a('<i class="fa-solid fa-plus" aria-hidden="true"></i> เพิ่มผู้ใช้', ['create'], ['class' => 'btn-sq c-teal'])]) ?>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px">
  <?= Html::a('ทั้งหมด', ['index'], ['class' => 'btn-sq mini ' . ($filter === '' ? 'c-sky' : 'ghost')]) ?>
  <?php foreach (Rbac::ROLES as $r => $_): ?>
    <?= Html::a(Html::encode(User::ROLES[$r]), ['index', 'role' => $r], ['class' => 'btn-sq mini ' . ($filter === $r ? 'c-sky' : 'ghost')]) ?>
  <?php endforeach ?>
</div>

<section class="glass admin-card">
  <table class="table admin-table">
    <thead><tr><th>ชื่อผู้ใช้</th><th>ชื่อ-นามสกุล</th><th>บทบาท</th><th>สิทธิ์</th><th>สถานะ</th><th class="text-end">จัดการ</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): $r = $roles[$u->id]; ?>
      <tr style="<?= $u->status === User::STATUS_ACTIVE ? '' : 'opacity:.55' ?>">
        <td><b><?= Html::encode($u->username) ?></b><?= (int)$u->id === (int)Yii::$app->user->id ? ' <span class="tag">คุณ</span>' : '' ?></td>
        <td><?= Html::encode($u->fullname) ?></td>
        <td><?= Html::encode(User::ROLES[$r] ?? '—') ?></td>
        <td><small class="muted"><?= Html::encode(implode(' · ', array_map(fn($p) => Rbac::PERMISSIONS[$p->name] ?? $p->name, $auth->getPermissionsByUser($u->id)))) ?></small></td>
        <td><?= $u->status === User::STATUS_ACTIVE ? '<span class="tag on">ใช้งาน</span>' : '<span class="tag off">ปิด</span>' ?></td>
        <td class="text-end"><?= Html::a('แก้ไข', ['update', 'id' => $u->id], ['class' => 'btn-sq ghost mini']) ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
</section>
