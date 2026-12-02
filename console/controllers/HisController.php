<?php

namespace console\controllers;

use common\helpers\NameMasker;
use common\services\his\HisAdapterInterface;
use common\services\his\HosxpAdapter;
use common\services\QueueException;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\db\Connection;
use yii\helpers\Console;

/**
 * เครื่องมือเชื่อม HIS
 *
 *   php yii his/check [VN|HN]   ตรวจการเชื่อมต่อ และลองค้น Visit (ชื่อปิดบัง)
 *   php yii his/mock-seed [30]  สร้างฐาน HOSxP จำลอง + Visit วันนี้ (เฉพาะฐานชื่อ *_dev / *_test)
 */
class HisController extends Controller
{
    public function actionCheck(string $input = ''): int
    {
        $cfg = \common\models\HisSettings::current();
        $his = Yii::$container->get(HisAdapterInterface::class);
        $this->stdout("HIS driver: {$cfg->driver} (" . get_class($his) . ') · ค่าจาก ' . ($cfg->isStored() ? 'หน้าตั้งค่า (app_setting)' : 'ไฟล์ config') . "\n");

        if ($his instanceof HosxpAdapter) {
            try {
                $info = $his->ping();
            } catch (\Throwable $e) {
                $this->stderr('✘ เชื่อมต่อ HOSxP ไม่ได้: ' . $e->getMessage() . "\n", Console::FG_RED);
                return ExitCode::UNAVAILABLE;
            }
            $this->stdout("✔ HOSxP {$info['server']} · Visit วันนี้ {$info['today']} รายการ\n", Console::FG_GREEN);
        }

        if ($input !== '') {
            try {
                $row = $his->findVisit($input) ?? $his->findTodayVisitByHn($input);
            } catch (QueueException $e) {
                $this->stderr('✘ ' . $e->getMessage() . "\n", Console::FG_RED);
                return ExitCode::UNAVAILABLE;
            }
            if (!$row) {
                $this->stdout("ไม่พบ Visit ของ \"{$input}\"\n", Console::FG_YELLOW);
                return ExitCode::DATAERR;
            }
            $this->stdout(sprintf("VN %s · HN %s · วันที่ %s · %s · เกิด %s\n",
                $row['vn'], $row['hn'], $row['visit_date'],
                NameMasker::mask($row['pname'], $row['fname'], $row['lname']), $row['birthdate'] ?? '-'));
        }
        return ExitCode::OK;
    }

    public function actionMockSeed(int $count = 30): int
    {
        $db = self::writableMock(Yii::$app->get('hosxp'));
        self::createMockSchema($db);

        $today = date('Y-m-d');
        $yymmdd = sprintf('%02d', ((int)date('Y') + 543) % 100) . date('md');
        mt_srand((int)date('Ymd') + 1);
        $first = $last = null;
        for ($i = 1; $i <= $count; $i++) {
            $hn = sprintf('%09d', 12000 + $i * 41);
            $p = SeedController::demoPerson($i);
            $time = date('H:i:s', strtotime('07:30:00') + $i * 137);
            $vn = $yymmdd . str_replace(':', '', $time);   // HOSxP: yymmddhhmmss
            $db->createCommand()->upsert('patient', [
                'hn' => $hn, 'pname' => $p['pname'], 'fname' => $p['fname'], 'lname' => $p['lname'],
                'birthday' => $p['birthdate'], 'sex' => $p['pname'] === 'ด.ช.' ? '1' : '2',
            ])->execute();
            $db->createCommand()->upsert('ovst', [
                'vn' => $vn, 'hn' => $hn, 'vstdate' => $today, 'vsttime' => $time,
                'main_dep' => $i % 3 === 0 ? '011' : '010', 'cur_dep' => '001', 'spclty' => '03', 'pttype' => '89', 'oqueue' => $i,
            ])->execute();
            $first ??= "VN {$vn} / HN {$hn}";
            $last = "VN {$vn} / HN {$hn}";
        }
        $this->stdout("✔ HOSxP mock ({$db->dsn}): {$count} visits วันที่ {$today}\n  แรก: {$first}\n  สุดท้าย: {$last}\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    /** สร้างตารางจำลองจาก console/data/hosxp-mock-schema.sql (ใช้ใน test ด้วย) */
    public static function createMockSchema(Connection $db): void
    {
        foreach (array_filter(array_map('trim', explode(';', (string)file_get_contents(Yii::getAlias('@console/data/hosxp-mock-schema.sql'))))) as $sql) {
            if (!preg_match('/^(--[^\n]*\n\s*)*$/', $sql . "\n")) {
                $db->createCommand($sql)->execute();
            }
        }
    }

    /** การเชื่อมต่อแบบเขียนได้ไปยังฐานจำลองเท่านั้น — กันการเขียนลงฐาน HOSxP จริงโดยไม่ตั้งใจ */
    public static function writableMock(Connection $hosxp): Connection
    {
        if (!preg_match('/dbname=\w+_(dev|test)\b/', $hosxp->dsn)) {
            throw new \RuntimeException("ปฏิเสธ: {$hosxp->dsn} ไม่ใช่ฐานจำลอง (ชื่อต้องลงท้าย _dev หรือ _test)");
        }
        return new Connection([
            'dsn' => $hosxp->dsn,
            'username' => $hosxp->username,
            'password' => $hosxp->password,
            'charset' => $hosxp->charset,
        ]);
    }
}
