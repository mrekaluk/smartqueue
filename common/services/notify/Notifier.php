<?php

namespace common\services\notify;

use common\helpers\QrToken;
use common\models\NotifyLog;
use common\models\NotifySubscription as Sub;
use common\models\QueueTicket as T;
use common\services\BoardService;
use Yii;
use yii\db\IntegrityException;

/**
 * กฎแจ้งเตือน + ส่งผ่านทุกช่องทาง
 *
 * ประเมินจาก "สถานะปัจจุบัน" ของผู้ป่วย (ไม่ใช่จาก event ทีละรายการ) แล้วกันส่งซ้ำด้วย notify_log.dedupe_key
 * ทำให้ worker ที่หยุดไปแล้วกลับมาทำงานจะไม่ยิงแจ้งเตือนย้อนหลังที่ไม่ตรงกับสถานะแล้ว
 */
class Notifier
{
    /** @param array<string,SenderInterface> $senders channel => sender */
    public function __construct(
        private readonly BoardService $board,
        private readonly array $senders,
    ) {
    }

    public function hasChannel(string $channel): bool
    {
        return isset($this->senders[$channel]);
    }

    /** @return Message[] */
    public function messagesFor(string $vn, int $notifyBefore): array
    {
        $state = $this->board->patientState($vn);
        $t = $state['active'] ?? null;
        if (!$t) {
            return [];
        }
        $d = $state['data']['ticket'];
        $prev = $state['previous'];
        $url = QrToken::url($vn);
        $tag = 'sq-' . $t->id;
        $no = $t->queue_no;
        $point = $d['point'];

        if ($t->status === T::CALLED) {
            return [new Message(["call:{$t->id}:{$t->call_count}"], "🔔 ถึงคิว {$no} แล้ว", 'เชิญที่ ' . ($d['room'] ?? '') . " · {$point}", $url, $tag)];
        }
        if ($t->status === T::SKIPPED) {
            return [new Message(["skip:{$t->id}"], "⚠️ เรียกคิว {$no} แล้วไม่พบ", "กรุณาติดต่อเจ้าหน้าที่ที่ {$point}", $url, $tag)];
        }
        if ($t->status !== T::WAITING) {
            return [];
        }

        $near = $d['ahead'] !== null && $d['ahead'] < $notifyBefore;
        $wait = $d['ahead'] === null ? '' : ($d['ahead'] === 0 ? ' · คิวถัดไป' : " · อีก {$d['ahead']} คิว");
        if ($prev && (int)$prev->service_point_id !== (int)$t->service_point_id && $prev->status === T::COMPLETED) {
            // ย้ายจุด (เช่น ไปการเงิน) — บอกจำนวนคิวไปด้วยเลยนับเป็นเรื่อง "ใกล้ถึงคิว" แล้ว ถ้าใกล้
            $keys = $near ? ["next:{$t->id}", "near:{$t->id}"] : ["next:{$t->id}"];
            return [new Message($keys, "➡️ ขั้นต่อไป: {$point}", "คิว {$no}{$wait}", $url, $tag)];
        }
        if ($near) {
            return [new Message(["near:{$t->id}"], "⏳ ใกล้ถึงคิว {$no}", 'อีก ' . ($d['ahead'] + 1) . " คิว กรุณารอใกล้ {$point}", $url, $tag)];
        }
        return [];
    }

    /**
     * ประเมินและส่งให้ทุก subscription ของ VN ที่มีคิววันนี้ในจุดที่เปลี่ยนแปลง
     * @param int[] $pointIds
     * @return int จำนวนข้อความที่ส่งสำเร็จ
     */
    public function processPoints(array $pointIds): int
    {
        if (!$pointIds || !$this->senders) {
            return 0;
        }
        $vns = T::find()->select('vn')->distinct()
            ->where(['queue_date' => date('Y-m-d'), 'service_point_id' => $pointIds])->column();
        if (!$vns) {
            return 0;
        }
        $sent = 0;
        $subs = Sub::findLive()->andWhere(['vn' => $vns, 'channel' => array_keys($this->senders)])->orderBy(['vn' => SORT_ASC])->all();
        $cache = [];
        foreach ($subs as $sub) {
            $messages = $cache[$sub->vn . ':' . $sub->notify_before] ??= $this->messagesFor($sub->vn, (int)$sub->notify_before);
            foreach ($messages as $m) {
                $sent += $this->deliver($sub, $m) ? 1 : 0;
            }
        }
        return $sent;
    }

    /** ส่งข้อความเดียวให้ subscription เดียว ถ้ายังไม่เคยส่งเรื่องนี้ */
    public function deliver(Sub $sub, Message $m): bool
    {
        $now = date('Y-m-d H:i:s');
        $log = new NotifyLog([
            'subscription_id' => $sub->id,
            'dedupe_key' => $m->keys[0],
            'message' => mb_substr($m->title . ' · ' . $m->body, 0, 255),
            'result' => 'failed',
            'error' => 'sending',
            'sent_at' => $now,
        ]);
        try {
            if (NotifyLog::find()->where(['subscription_id' => $sub->id, 'dedupe_key' => $m->keys])->exists()) {
                return false;
            }
            $log->insert(false);   // unique (subscription_id, dedupe_key) = จองเรื่องนี้ก่อนส่ง
        } catch (IntegrityException) {
            return false;
        }

        $r = $this->senders[$sub->channel]->send($sub, $m);
        $log->updateAttributes(['result' => $r->ok ? 'sent' : 'failed', 'error' => $r->error]);
        foreach (array_slice($m->keys, 1) as $k) {
            Yii::$app->db->createCommand()->insert(NotifyLog::tableName(), [
                'subscription_id' => $sub->id, 'dedupe_key' => $k, 'message' => '(รวมในข้อความ ' . $m->keys[0] . ')',
                'result' => $r->ok ? 'sent' : 'failed', 'sent_at' => $now,
            ])->execute();
        }
        if ($r->gone) {
            $sub->updateAttributes(['status' => Sub::REVOKED]);
        }
        if (!$r->ok) {
            Yii::warning("notify {$sub->channel}#{$sub->id} {$m->keys[0]} failed: {$r->error}", __METHOD__);
        }
        return $r->ok;
    }
}
