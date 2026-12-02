<?php

/** @var yii\web\View $this */

use common\models\DisplayDevice;
use common\models\Route;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use common\models\User;
use common\rbac\Rbac;
use common\helpers\Icon;
use yii\helpers\Url;

$this->title = 'ตั้งค่า · SmartQueue';
$u = Yii::$app->user;
$cards = array_filter([
    $u->can(Rbac::MASTER_MANAGE) ? ['hospital', 'จุดบริการ', ServicePoint::find()->count() . ' จุด · อักษรนำหน้าคิว สี ลำดับ', '/admin/point/index'] : null,
    $u->can(Rbac::MASTER_MANAGE) ? ['door-open', 'ห้องบริการ', ServiceRoom::find()->count() . ' ห้อง · ชื่อที่ใช้เรียก ประเภทห้อง', '/admin/room/index'] : null,
    $u->can(Rbac::MASTER_MANAGE) ? ['route', 'เส้นทางบริการ', Route::find()->count() . ' เส้นทาง · ลำดับจุดที่ผู้ป่วยต้องไป', '/admin/route/index'] : null,
    $u->can(Rbac::ANNOUNCEMENT_MANAGE) ? ['bullhorn', 'ประกาศบนจอ', 'ข้อความแถบวิ่งบนจอทีวี', '/admin/announcement/index'] : null,
    $u->can(Rbac::MASTER_MANAGE) ? ['tv', 'จอทีวี', DisplayDevice::find()->count() . ' จอ · URL สำหรับตั้งบนทีวี และสถานะออนไลน์', '/admin/display/index'] : null,
    $u->can(Rbac::USER_MANAGE) ? ['users', 'ผู้ใช้และสิทธิ์', User::find()->where(['status' => User::STATUS_ACTIVE])->count() . ' บัญชีที่ใช้งาน · บทบาท รหัสผ่าน', '/admin/user/index'] : null,
    $u->can(Rbac::SYSTEM_MANAGE) ? ['plug', 'เชื่อมต่อ HOSxP', (\common\models\HisSettings::current()->driver === 'hosxp' ? 'เชื่อม HOSxP อยู่' : 'ใช้ข้อมูลตัวอย่าง') . ' · เซิร์ฟเวอร์ ฐานข้อมูล บัญชีอ่านอย่างเดียว', '/admin/system/his'] : null,
    $u->can(Rbac::SYSTEM_MANAGE) ? ['stethoscope', 'ทดสอบการเชื่อมต่อ', 'ฐานข้อมูล HOSxP Realtime จอทีวี LINE เครื่องสแกน/พิมพ์', '/admin/system/index'] : null,
    $u->can(Rbac::AUDIT_VIEW) ? ['clock-rotate-left', 'ประวัติการแก้ไข', 'ใคร แก้อะไร เมื่อไร', '/admin/audit/index'] : null,
]);
?>
<?= $this->render('_head', ['icon' => 'gear', 'title' => 'ตั้งค่าระบบ', 'action' => null]) ?>
<div class="admin-grid">
  <?php foreach ($cards as [$ic, $t, $d, $url]): ?>
    <a class="glass" href="<?= Url::to([$url]) ?>"><span style="font-size:28px;color:var(--teal)"><?= Icon::i($ic) ?></span><b><?= $t ?></b><span><?= $d ?></span></a>
  <?php endforeach ?>
</div>
