<?php

namespace console\controllers;

use common\models\Announcement;
use common\models\DisplayDevice;
use common\models\Patient;
use common\models\Route;
use common\models\RouteStep;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use common\models\User;
use common\models\Visit;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * ข้อมูลตั้งต้นของโครงการนำร่อง
 *
 *   php yii seed/master   จุดบริการ 3 จุด ห้องย่อย เส้นทาง จอ ประกาศ ผู้ใช้ทดสอบ
 *   php yii seed/demo     ผู้ป่วย/Visit ตัวอย่างของวันนี้ (แทน HIS ระหว่างพัฒนา)
 */
class SeedController extends Controller
{
    /** รหัสผ่านของบัญชีทดสอบ (เฉพาะ dev) */
    public const DEV_PASSWORD = 'SmartQ@dev2569';

    public function actionMaster(): int
    {
        $tx = Yii::$app->db->beginTransaction();

        $points = [
            'PED' => ['คลินิกตรวจโรคเด็ก', 'Pediatric Clinic', 'K', 'sky', [
                ['SCR', 'คัดกรอง / ซักประวัติ', 'screen', 'teal'],
                ['EX1', 'ห้องตรวจ 1', 'exam', 'sky'],
                ['EX2', 'ห้องตรวจ 2', 'exam', 'pink'],
                ['EX3', 'ห้องตรวจ 3', 'exam', 'amber'],
            ]],
            'WCC' => ['ตรวจสุขภาพเด็กดี', 'Well Child Clinic', 'W', 'pink', [
                ['SCR', 'คัดกรอง / ชั่งวัด', 'screen', 'teal'],
                ['EX1', 'ห้องตรวจแพทย์', 'exam', 'sky'],
                ['VAC', 'ห้องฉีดวัคซีน', 'vaccine', 'pink'],
            ]],
            'FIN' => ['ห้องการเงิน', 'Cashier', 'F', 'green', [
                ['C1', 'ช่อง 1', 'cashier', 'green'],
                ['C2', 'ช่อง 2', 'cashier', 'sky'],
            ]],
        ];
        $ids = [];
        $i = 0;
        foreach ($points as $code => [$name, $en, $prefix, $color, $rooms]) {
            $p = ServicePoint::findOne(['code' => $code]) ?? new ServicePoint(['code' => $code]);
            $p->setAttributes(['name' => $name, 'name_en' => $en, 'prefix' => $prefix, 'color' => $color, 'sort_order' => ++$i, 'is_active' => 1], false);
            $p->save(false);
            $ids[$code] = $p->id;
            foreach ($rooms as $j => [$rc, $rn, $type, $rcolor]) {
                $r = ServiceRoom::findOne(['service_point_id' => $p->id, 'code' => $rc]) ?? new ServiceRoom(['service_point_id' => $p->id, 'code' => $rc]);
                $r->setAttributes(['name' => $rn, 'room_type' => $type, 'color' => $rcolor, 'sort_order' => $j + 1, 'is_open' => 1], false);
                $r->save(false);
            }
            if (!DisplayDevice::findOne(['device_key' => 'TV-' . $code])) {
                (new DisplayDevice(['service_point_id' => $p->id, 'device_key' => 'TV-' . $code, 'name' => 'Android TV ' . $name]))->save(false);
            }
        }

        $routes = [
            'เด็กป่วย' => [
                [$ids['PED'], 'screen', 'ซักประวัติ / วัดสัญญาณชีพ', 0],
                [$ids['PED'], 'exam', 'ตรวจโดยแพทย์', 0],
                [$ids['FIN'], 'cashier', 'ห้องการเงิน', 1],
            ],
            'เด็กดี / วัคซีน' => [
                [$ids['WCC'], 'screen', 'ชั่งน้ำหนัก วัดส่วนสูง ประเมินพัฒนาการ', 0],
                [$ids['WCC'], 'exam', 'ตรวจร่างกายโดยแพทย์', 0],
                [$ids['WCC'], 'vaccine', 'ฉีดวัคซีน + สังเกตอาการ 30 นาที', 0],
                [$ids['FIN'], 'cashier', 'ห้องการเงิน', 1],
            ],
        ];
        foreach ($routes as $name => $steps) {
            $route = Route::findOne(['name' => $name]) ?? new Route(['name' => $name, 'is_active' => 1]);
            $route->save(false);
            RouteStep::deleteAll(['route_id' => $route->id]);
            foreach ($steps as $n => [$pid, $type, $label, $opt]) {
                (new RouteStep(['route_id' => $route->id, 'step_no' => $n + 1, 'service_point_id' => $pid, 'room_type' => $type, 'label' => $label, 'is_optional' => $opt]))->save(false);
            }
        }

        if (!Announcement::find()->exists()) {
            foreach ([
                'กรุณาสวมหน้ากากอนามัย และล้างมือด้วยเจลแอลกอฮอล์',
                'เด็กที่มีไข้สูง ซึม หรือหายใจหอบ แจ้งเจ้าหน้าที่ทันที',
                'สแกน QR บนใบนำทาง เพื่อติดตามคิวบนมือถือ ไม่ต้องรอหน้าห้อง',
            ] as $k => $m) {
                (new Announcement(['message' => $m, 'sort_order' => $k, 'is_active' => 1]))->save(false);
            }
        }

        foreach ([
            ['admin', 'ผู้ดูแลระบบ', User::ROLE_ADMIN],
            ['nurse', 'พยาบาล คัดกรอง', User::ROLE_STAFF],
            ['doctor', 'พญ. สมใจ ใจดี', User::ROLE_DOCTOR],
            ['cashier', 'เจ้าหน้าที่การเงิน', User::ROLE_STAFF],
            ['exec', 'ผู้บริหาร', User::ROLE_EXECUTIVE],
        ] as [$u, $full, $role]) {
            $user = User::findOne(['username' => $u]) ?? new User(['username' => $u]);
            $user->fullname = $full;
            $user->role = $role;
            $user->email = $u . '@smartqueue.test';
            $user->status = User::STATUS_ACTIVE;
            if ($user->isNewRecord) {
                $user->setPassword(self::DEV_PASSWORD);
                $user->generateAuthKey();
            }
            $user->save(false);
            \common\rbac\Rbac::assign($user, $role);
        }

        $tx->commit();
        $this->stdout("✔ master data: 3 จุด, " . ServiceRoom::find()->count() . " ห้อง, " . Route::find()->count() . " เส้นทาง, ผู้ใช้ทดสอบ 5 บัญชี\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    /** @param int $count จำนวน Visit ตัวอย่าง */
    public function actionDemo(int $count = 30): int
    {
        $today = date('Y-m-d');
        $yymmdd = sprintf('%02d', ((int)date('Y') + 543) % 100) . date('md');
        mt_srand((int)date('Ymd'));
        for ($i = 1; $i <= $count; $i++) {
            $hn = sprintf('65%07d', 10000 + $i * 37);
            $p = Patient::findOne($hn) ?? new Patient(['hn' => $hn]);
            $p->setAttributes(self::demoPerson($i), false);
            $p->save(false);

            $vn = $yymmdd . sprintf('%06d', $i);
            $v = Visit::findOne($vn) ?? new Visit(['vn' => $vn]);
            $v->setAttributes(['hn' => $hn, 'visit_date' => $today], false);
            $v->save(false);
        }
        $this->stdout("✔ demo visits for {$today}: VN {$yymmdd}000001 – {$yymmdd}" . sprintf('%06d', $count) . "\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    /** ชื่อ/วันเกิดตัวอย่างของเด็กคนที่ $i (ใช้ร่วมกับ his/mock-seed) — เรียก mt_srand ก่อนเพื่อให้ได้ค่าเดิมทุกครั้ง */
    public static function demoPerson(int $i): array
    {
        $boys = ['ธนกร', 'ภูมิ', 'กันต์', 'ปัณณวัฒน์', 'ธีรภัทร', 'ณภัทร', 'พีรวิชญ์', 'กวิน', 'ภูริ', 'อชิระ'];
        $girls = ['ปิยดา', 'ณิชา', 'พิมพ์ชนก', 'ใบเตย', 'กัญญาณัฐ', 'ปุณยวีร์', 'ชนัญชิดา', 'อรปรียา', 'ณัฐณิชา', 'มินตรา'];
        $last = ['สุขใจ', 'วงศ์ไทย', 'แก้วมณี', 'ศรีสุข', 'บุญมา', 'ทองดี', 'พรหมมา', 'จันทร์เพ็ญ', 'รัตนพงศ์', 'กิตติกุล'];
        $boy = $i % 2 === 1;
        $ageDays = mt_rand(60, 12 * 365);
        return [
            'pname' => $boy ? 'ด.ช.' : 'ด.ญ.',
            'fname' => ($boy ? $boys : $girls)[$i % 10],
            'lname' => $last[($i * 3) % 10],
            'birthdate' => date('Y-m-d', strtotime("-{$ageDays} days")),
        ];
    }
}
