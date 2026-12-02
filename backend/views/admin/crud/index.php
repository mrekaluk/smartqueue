<?php

/** @var yii\web\View $this */
/** @var backend\components\CrudController $c */
/** @var yii\data\ActiveDataProvider $provider */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\LinkPager;

$this->title = $c->title . ' · ตั้งค่า';
$models = $provider->getModels();
?>
<?= $this->render('@backend/views/admin/_head', ['icon' => $c->icon, 'title' => $c->title, 'action' => Html::a('<i class="fa-solid fa-plus" aria-hidden="true"></i> เพิ่ม' . $c->noun, ['create'], ['class' => 'btn-sq c-teal'])]) ?>

<?php if ($n = $c->notice()): ?><div class="admin-flash err"><?= $n ?></div><?php endif ?>
<section class="glass admin-card">
  <table class="table admin-table">
    <thead><tr>
      <?php foreach ($c->columns() as [$v, $label]): ?><th><?= Html::encode($label) ?></th><?php endforeach ?>
      <th class="text-end">จัดการ</th>
    </tr></thead>
    <tbody>
    <?php foreach ($models as $m): ?>
      <tr>
        <?php foreach ($c->columns() as [$v, $label]): ?>
          <td><?= $v instanceof Closure ? $v($m) : Html::encode(\yii\helpers\ArrayHelper::getValue($m, $v)) ?></td>
        <?php endforeach ?>
        <td class="text-end text-nowrap">
          <?= Html::a('แก้ไข', ['update', 'id' => $m->primaryKey], ['class' => 'btn-sq ghost mini']) ?>
          <?= Html::a('ลบ', ['delete', 'id' => $m->primaryKey], ['class' => 'btn-sq ghost mini danger', 'data-method' => 'post',
              'data-confirm' => 'ลบ "' . $c->label($m) . '" ? (ถ้ามีข้อมูลคิวอ้างอิง ระบบจะไม่ให้ลบ ให้ปิดใช้งานแทน)']) ?>
        </td>
      </tr>
    <?php endforeach ?>
    <?php if (!$models): ?><tr><td colspan="99" class="muted" style="padding:18px">ยังไม่มีข้อมูล</td></tr><?php endif ?>
    </tbody>
  </table>
  <?= LinkPager::widget(['pagination' => $provider->pagination]) ?>
</section>
