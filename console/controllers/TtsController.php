<?php

namespace console\controllers;

use common\services\VoiceClips;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * ไฟล์เสียงเรียกคิวภาษาไทยของจอทีวี
 *
 *   php yii tts/build    สร้าง/อัปเดตไฟล์เสียง + manifest (รันหลังเพิ่ม/เปลี่ยนชื่อห้อง ถ้าเซิร์ฟเวอร์ไม่มี TTS)
 *   php yii tts/status   ดูว่ามีไฟล์ครบหรือไม่
 */
class TtsController extends Controller
{
    public function actionBuild(): int
    {
        $v = Yii::$container->get(VoiceClips::class);
        if ($v->engine !== 'none' && !$v->engineAvailable()) {
            $this->stderr("⚠️ tts.engine = {$v->engine} แต่เครื่องนี้ไม่มีโปรแกรมนั้น — ใช้เฉพาะไฟล์ใน audio/th/custom/\n", Console::FG_YELLOW);
        }
        $s = $v->build();
        $this->stdout("✔ ไฟล์เสียง: สร้างใหม่ {$s['made']} · ใช้ของเดิม {$s['kept']} · อัดเอง {$s['custom']}\n", Console::FG_GREEN);
        if ($s['missing']) {
            $this->stdout('ยังไม่มีเสียง: ' . implode(', ', $s['missing']) . "\n  (จอจะใช้เสียงพูดของเครื่อง หรือดิ๊งด่องอย่างเดียว)\n", Console::FG_YELLOW);
        }
        $this->stdout("โฟลเดอร์: {$v->dir}\n");
        return $s['missing'] ? ExitCode::UNAVAILABLE : ExitCode::OK;
    }

    public function actionStatus(): int
    {
        $v = Yii::$container->get(VoiceClips::class);
        $m = $v->manifest();
        $this->stdout("engine: {$v->engine} (" . ($v->engineAvailable() ? 'พร้อม' : 'ไม่มีในเครื่องนี้') . ")\n");
        if (!$m) {
            $this->stdout("ยังไม่มี manifest — รัน php yii tts/build\n", Console::FG_YELLOW);
            return ExitCode::UNAVAILABLE;
        }
        $this->stdout(sprintf("manifest %s · ท่อน %d · ห้อง %d · สร้างเมื่อ %s\n", $m['version'], count($m['clips']), count($m['rooms']), $m['built_at']));
        if ($miss = $v->missingRooms()) {
            $this->stdout('ห้องที่ยังไม่มีเสียง: ' . implode(', ', $miss) . "\n", Console::FG_YELLOW);
        }
        return ExitCode::OK;
    }
}
