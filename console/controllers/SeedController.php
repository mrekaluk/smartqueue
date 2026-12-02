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
            if (!DisplayDevice::find()->where(['service_point_id' => $p->id])->exists()) {
                (new DisplayDevice(['service_point_id' => $p->id, 'name' => 'Android TV ' . $name]))->save();   // รหัสจอสุ่ม (default ของ model)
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

        // บัญชีทดสอบใช้รหัสผ่านที่อยู่ใน repo สาธารณะ → ไม่สร้างบนเครื่องจริง (ใช้ php yii user/create แทน)
        foreach (YII_ENV_PROD ? [] : [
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
        $this->stdout("✔ master data: 3 จุด, " . ServiceRoom::find()->count() . " ห้อง, " . Route::find()->count() . " เส้นทาง"
            . (YII_ENV_PROD ? "\n  ต่อไป: php yii user/create <username> admin\n" : ", ผู้ใช้ทดสอบ 5 บัญชี\n"), Console::FG_GREEN);
        return ExitCode::OK;
    }

    /** @param int $count จำนวน Visit ตัวอย่าง */
    public function actionDemo(int $count = 30): int
    {
        if (YII_ENV_PROD) {
            $this->stderr("ปฏิเสธ: ห้ามสร้าง Visit ตัวอย่างบน production\n", Console::FG_RED);
            return ExitCode::NOPERM;
        }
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

    /**
     * ข้อมูลย้อนหลังจำลอง (dev/demo เท่านั้น) สำหรับ Dashboard/รายงาน: วันจันทร์–ศุกร์ ย้อนหลัง N วัน
     * คนมาเยอะช่วง 8–10 โมง ต่อคิวตามจำนวนห้องที่มีจริง เวลาบริการสุ่มแบบ log-normal และมีคนไม่มาตามเรียกบ้าง
     * รันซ้ำได้ (ลบของเดิมของวันที่เหล่านั้นก่อน — เฉพาะ VN ที่ขึ้นต้นด้วยรหัสวัน + 9)
     */
    public function actionHistory(int $days = 21): int
    {
        if (YII_ENV_PROD) {
            $this->stderr("ปฏิเสธ: ห้ามสร้างข้อมูลจำลองบน production\n", Console::FG_RED);
            return ExitCode::NOPERM;
        }
        $db = Yii::$app->db;
        $routes = Route::find()->with('steps.servicePoint')->where(['is_active' => 1])->orderBy('id')->all();
        $rooms = $roomName = [];
        foreach (ServiceRoom::find()->all() as $r) {
            $rooms[$r->service_point_id][$r->room_type][] = (int)$r->id;
            $roomName[$r->id] = $r->name;
        }
        $mean = ['screen' => 4.0, 'exam' => 9.0, 'vaccine' => 5.0, 'cashier' => 2.5];   // นาที
        $logn = function (float $m) {                                                 // log-normal, sigma 0.45
            $z = sqrt(-2 * log(max(1e-9, mt_rand() / mt_getrandmax()))) * cos(2 * M_PI * mt_rand() / mt_getrandmax());
            return (int)round($m * 60 * exp(0.45 * $z - 0.1));
        };
        mt_srand(20261130);
        $made = 0;
        for ($back = $days; $back >= 1; $back--) {
            $ts = strtotime("-{$back} days 00:00:00");
            if ((int)date('N', $ts) >= 6) {
                continue;
            }
            $date = date('Y-m-d', $ts);
            $yymmdd = sprintf('%02d', ((int)date('Y', $ts) + 543) % 100) . date('md', $ts);
            $db->createCommand()->delete('{{%queue_ticket}}', ['and', ['queue_date' => $date], ['like', 'vn', $yymmdd . '9%', false]])->execute();

            $n = mt_rand(45, 80);
            $visits = [];
            for ($i = 1; $i <= $n; $i++) {
                // เวลามาถึงแบบสามเหลี่ยม 07:30–11:45 ยอด 08:45
                $u = mt_rand() / mt_getrandmax();
                $a = 7.5; $b = 11.75; $c = 8.75;
                $h = $u < ($c - $a) / ($b - $a) ? $a + sqrt($u * ($b - $a) * ($c - $a)) : $b - sqrt((1 - $u) * ($b - $a) * ($b - $c));
                $route = $routes[mt_rand(1, 100) <= 62 ? 0 : min(1, count($routes) - 1)];
                $vn = $yymmdd . '9' . sprintf('%05d', $i);
                $hn = sprintf('66%07d', 50000 + ($back * 97 + $i * 13) % 40000);
                $age = mt_rand(30, 12 * 365);
                $person = self::demoPerson($i);
                $db->createCommand()->upsert('{{%patient}}', ['hn' => $hn, 'pname' => $person['pname'], 'fname' => $person['fname'], 'lname' => $person['lname'],
                    'birthdate' => date('Y-m-d', $ts - $age * 86400)], false)->execute();
                $db->createCommand()->upsert('{{%visit}}', ['vn' => $vn, 'hn' => $hn, 'route_id' => $route->id, 'visit_date' => $date], false)->execute();
                $visits[] = ['vn' => $vn, 'route' => $route, 'ready' => $ts + (int)($h * 3600), 'prio' => $age < 365 ? 1 : 0, 'alive' => true, 'nums' => []];
            }

            $counter = [];
            $maxSteps = max(array_map(fn($r) => count($r->steps), $routes));
            for ($k = 0; $k < $maxSteps; $k++) {
                $lanes = [];   // (point, room_type) => visits ที่ถึงขั้นนี้
                foreach ($visits as $vi => $v) {
                    $step = $v['route']->steps[$k] ?? null;
                    if (!$v['alive'] || !$step || ($step->is_optional && mt_rand(1, 100) > 72)) {
                        $visits[$vi]['alive'] = false;   // จบเส้นทาง / ข้ามขั้น "ถ้ามี" (ขั้นสุดท้าย)
                        continue;
                    }
                    $lanes[$step->service_point_id . '|' . $step->room_type][] = $vi;
                }
                foreach ($lanes as $key => $members) {
                    [$pid, $type] = explode('|', $key);
                    $servers = $rooms[$pid][$type] ?? [];
                    if (!$servers) {
                        continue;
                    }
                    $free = array_fill(0, count($servers), 0);
                    usort($members, fn($x, $y) => $visits[$x]['ready'] <=> $visits[$y]['ready']);
                    foreach ($members as $vi) {
                        $v = &$visits[$vi];
                        $step = $v['route']->steps[$k];
                        $point = $step->servicePoint;
                        $v['nums'][$pid] ??= $point->prefix . str_pad((string)($counter[$pid] = ($counter[$pid] ?? 0) + 1), 3, '0', STR_PAD_LEFT);
                        $s = array_keys($free, min($free))[0];
                        $called = max($v['ready'], $free[$s]) + mt_rand(5, 40);
                        $noshow = $type === 'exam' && mt_rand(1, 100) <= 3;
                        $finish = $noshow ? null : $called + max(45, $logn($mean[$type]));
                        $db->createCommand()->insert('{{%queue_ticket}}', [
                            'vn' => $v['vn'], 'queue_date' => $date, 'service_point_id' => $pid, 'service_room_id' => $noshow ? null : $servers[$s],
                            'room_type' => $type, 'queue_no' => $v['nums'][$pid], 'step_no' => $step->step_no, 'priority' => $v['prio'],
                            'status' => $noshow ? 'SKIPPED' : 'COMPLETED', 'call_count' => $noshow ? 3 : 1,
                            'checkin_at' => date('Y-m-d H:i:s', $v['ready']), 'called_at' => date('Y-m-d H:i:s', $called),
                            'served_at' => $noshow ? null : date('Y-m-d H:i:s', $called + 20), 'finished_at' => $finish ? date('Y-m-d H:i:s', $finish) : null,
                        ])->execute();
                        $tid = (int)$db->getLastInsertID();
                        $ev = [[$v['ready'], 'checkin', null], [$called, 'call', ['room' => $roomName[$servers[$s]]]]];
                        $ev[] = $noshow ? [$called + 300, 'skip', null] : [$finish, 'finish', null];
                        foreach ($ev as [$t, $act, $payload]) {
                            $db->createCommand()->insert('{{%queue_event}}', ['queue_ticket_id' => $tid, 'service_point_id' => $pid, 'action' => $act,
                                'payload' => $payload ? json_encode($payload) : null, 'created_at' => date('Y-m-d H:i:s', $t)])->execute();
                        }
                        if ($noshow) {
                            $v['alive'] = false;
                        } else {
                            $free[$s] = $finish;
                            $v['ready'] = $finish + mt_rand(30, 180);
                        }
                        unset($v);
                        $made++;
                    }
                }
            }
        }
        $this->stdout("✔ ข้อมูลย้อนหลังจำลอง {$days} วัน (จ.–ศ.): {$made} คิว\n", Console::FG_GREEN);
        return ExitCode::OK;
    }
}
