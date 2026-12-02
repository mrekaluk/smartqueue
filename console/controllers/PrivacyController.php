<?php

namespace console\controllers;

use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\db\Query;
use yii\helpers\Console;

/**
 * PDPA: ลบข้อมูลส่วนบุคคลที่หมดความจำเป็น — ตั้ง cron รันทุกคืน
 *
 *   php yii privacy/purge [--days=90] [--dry-run]
 *
 * - ผู้ป่วยที่ไม่มี Visit ภายใน N วัน: ลบชื่อ/วันเกิด และแทน HN ด้วยรหัสแฝง (HMAC) — Visit/คิวยังอยู่ รายงานย้อนหลังจึงยังนับได้
 *   (มาใหม่ครั้งหน้า ระบบดึงข้อมูลจาก HIS มาเก็บเป็นแถวใหม่ตามปกติ)
 * - ช่องทางแจ้งเตือนที่หมดอายุเกิน 1 วัน (endpoint ของ Web Push, LINE userId): ลบทิ้ง พร้อมประวัติการส่ง
 */
class PrivacyController extends Controller
{
    public ?int $days = null;
    public bool $dryRun = false;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['days', 'dryRun']);
    }

    public function optionAliases(): array
    {
        return ['n' => 'dryRun'];
    }

    public function actionPurge(): int
    {
        $days = $this->days ?? (int)(Yii::$app->params['privacy.retentionDays'] ?? 90);
        if ($days < 1) {
            $this->stderr("--days ต้องมากกว่า 0\n", Console::FG_RED);
            return ExitCode::USAGE;
        }
        $r = self::purge($days, $this->dryRun);
        $this->stdout(sprintf("%sผู้ป่วยที่ลบข้อมูลส่วนบุคคล: %d · ช่องทางแจ้งเตือนที่ลบ: %d (เก็บไว้ %d วัน)\n",
            $this->dryRun ? '[ทดลอง ไม่ได้เปลี่ยนข้อมูล] ' : '✔ ', $r['patients'], $r['subscriptions'], $days), Console::FG_GREEN);
        return ExitCode::OK;
    }

    /** @return array{patients:int,subscriptions:int} */
    public static function purge(int $days, bool $dryRun = false): array
    {
        $db = Yii::$app->db;
        $cutoff = date('Y-m-d', strtotime("-{$days} days"));
        $hns = (new Query())->select('p.hn')->from('{{%patient}} p')
            ->where(['not like', 'p.hn', 'X%', false])
            ->andWhere(['not exists', (new Query())->from('{{%visit}} v')->where('v.hn = p.hn')->andWhere(['>=', 'v.visit_date', $cutoff])])
            ->column($db);
        $subs = (new Query())->from('{{%notify_subscription}}')->where(['<', 'expires_at', date('Y-m-d H:i:s', time() - 86400)]);
        $result = ['patients' => count($hns), 'subscriptions' => (int)$subs->count('*', $db)];
        if ($dryRun) {
            return $result;
        }
        $secret = (string)Yii::$app->params['qrSecret'];
        foreach (array_chunk($hns, 500) as $chunk) {
            $tx = $db->beginTransaction();
            foreach ($chunk as $hn) {
                // HN ใหม่ไหลไปตาราง visit เองผ่าน FK ON UPDATE CASCADE
                $db->createCommand()->update('{{%patient}}', [
                    'hn' => 'X' . substr(hash_hmac('sha256', $hn, $secret), 0, 19),
                    'pname' => null, 'fname' => '', 'lname' => null, 'birthdate' => null,
                ], ['hn' => $hn])->execute();
            }
            $tx->commit();
        }
        $db->createCommand()->delete('{{%notify_subscription}}', ['<', 'expires_at', date('Y-m-d H:i:s', time() - 86400)])->execute();
        return $result;
    }
}
