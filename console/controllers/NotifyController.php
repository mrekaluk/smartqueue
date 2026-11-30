<?php

namespace console\controllers;

use common\models\NotifySubscription;
use common\services\notify\Notifier;
use Minishlink\WebPush\VAPID;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\db\Query;
use yii\helpers\Console;

/**
 * แจ้งเตือน Web Push / LINE OA
 *
 *   php yii notify/worker      ทำงานค้างไว้ (supervisor/launchd) อ่าน queue_event ใหม่ทุก 1 วินาทีแล้วส่งแจ้งเตือน
 *   php yii notify/run         ประมวลผลรอบเดียว (ทดสอบ/cron)
 *   php yii notify/status      ช่องทางที่เปิดใช้ + สถิติวันนี้
 *   php yii notify/vapid       สร้างคู่กุญแจ VAPID สำหรับ params-local.php
 */
class NotifyController extends Controller
{
    private const CURSOR = 'event_cursor';
    private bool $stop = false;

    public function actionWorker(float $sleep = 1.0): int
    {
        $this->stdout("notify worker เริ่มทำงาน (Ctrl-C เพื่อหยุด)\n", Console::FG_GREEN);
        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, fn() => $this->stop = true);
            pcntl_signal(SIGINT, fn() => $this->stop = true);
        }
        while (!$this->stop) {
            try {
                $n = $this->runOnce();
            } catch (\yii\db\Exception $e) {
                Yii::error('notify worker DB error: ' . $e->getMessage(), __METHOD__);
                Yii::$app->db->close();   // เชื่อมใหม่รอบหน้า
                $n = 0;
            }
            if ($n > 0) {
                $this->stdout(date('H:i:s') . " ส่ง {$n} ข้อความ\n");
            }
            usleep((int)($sleep * 1_000_000));
        }
        return ExitCode::OK;
    }

    public function actionRun(): int
    {
        $this->stdout('ส่ง ' . $this->runOnce() . " ข้อความ\n");
        return ExitCode::OK;
    }

    public function actionStatus(): int
    {
        $n = Yii::$container->get(Notifier::class);
        foreach ([NotifySubscription::WEBPUSH => 'Web Push', NotifySubscription::LINE => 'LINE OA'] as $ch => $label) {
            $live = (int)NotifySubscription::findLive()->andWhere(['channel' => $ch])->count();
            $this->stdout(sprintf("%-9s %s · ผู้รับวันนี้ %d\n", $label, $n->hasChannel($ch) ? 'เปิด' : 'ยังไม่ได้ตั้งค่า', $live));
        }
        $rows = (new Query())->select(['result', 'n' => 'COUNT(*)'])->from('{{%notify_log}}')
            ->where(['>=', 'sent_at', date('Y-m-d')])->groupBy('result')->all();
        foreach ($rows as $r) {
            $this->stdout("ข้อความวันนี้ {$r['result']}: {$r['n']}\n");
        }
        $this->stdout('cursor: ' . ($this->cursor() ?? '-') . "\n");
        return ExitCode::OK;
    }

    public function actionVapid(): int
    {
        $k = VAPID::createVapidKeys();
        $this->stdout("ใส่ใน common/config/params-local.php:\n    'push.vapidPublicKey' => '{$k['publicKey']}',\n    'push.vapidPrivateKey' => '{$k['privateKey']}',\n");
        return ExitCode::OK;
    }

    /** อ่าน queue_event ต่อจาก cursor แล้วประเมินแจ้งเตือนของจุดที่มีการเปลี่ยนแปลง */
    public function runOnce(): int
    {
        $db = Yii::$app->db;
        $cursor = $this->cursor();
        if ($cursor === null) {
            // เริ่มครั้งแรก: ไม่ย้อนส่งของเก่า
            $this->saveCursor((int)(new Query())->from('{{%queue_event}}')->max('id'));
            return 0;
        }
        $rows = (new Query())->select(['id', 'service_point_id'])->from('{{%queue_event}}')
            ->where(['>', 'id', $cursor])->orderBy(['id' => SORT_ASC])->limit(2000)->all($db);
        if (!$rows) {
            return 0;
        }
        $points = array_values(array_unique(array_map('intval', array_column($rows, 'service_point_id'))));
        $sent = Yii::$container->get(Notifier::class)->processPoints($points);
        $this->saveCursor((int)end($rows)['id']);
        return $sent;
    }

    private function cursor(): ?int
    {
        $v = (new Query())->select('value')->from('{{%notify_state}}')->where(['name' => self::CURSOR])->scalar();
        return $v === false ? null : (int)$v;
    }

    private function saveCursor(int $id): void
    {
        Yii::$app->db->createCommand()->upsert('{{%notify_state}}', ['name' => self::CURSOR, 'value' => (string)$id], ['value' => (string)$id])->execute();
    }
}
