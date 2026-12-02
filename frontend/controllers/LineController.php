<?php

namespace frontend\controllers;

use common\models\NotifySubscription as Sub;
use common\models\QueueTicket;
use common\services\notify\LineClient;
use Yii;
use yii\web\Controller;
use yii\web\Response;

/**
 * LINE OA webhook — ตั้งใน LINE Developers: https://<โดเมน>/index.php?r=line/webhook
 *
 * ผู้ปกครองส่งรหัส SQ-XXXXXX (กดจากหน้าคิว) → ผูก LINE userId กับ VN วันนี้
 * พิมพ์ "ยกเลิก" → หยุดแจ้งเตือนทุกคิวของ LINE นี้
 */
class LineController extends Controller
{
    public $enableCsrfValidation = false;   // LINE ส่ง POST จากภายนอก — ยืนยันด้วย X-Line-Signature แทน

    public function actionWebhook()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $req = Yii::$app->request;
        $line = Yii::$container->get(LineClient::class);
        if (!$line || !$req->isPost) {
            Yii::$app->response->statusCode = 404;
            return ['ok' => false];
        }
        $body = $req->getRawBody();
        if (!$line->verifySignature($body, (string)$req->headers->get('X-Line-Signature'))) {
            Yii::warning('LINE webhook: invalid signature', __METHOD__);
            Yii::$app->response->statusCode = 400;
            return ['ok' => false];
        }
        foreach (json_decode($body, true)['events'] ?? [] as $ev) {
            $reply = $this->handle($ev);
            if ($reply && !empty($ev['replyToken'])) {
                $line->reply($ev['replyToken'], $reply);
            }
        }
        return ['ok' => true];   // ตอบ 200 เสมอเมื่อลายเซ็นถูก (LINE จะไม่ส่งซ้ำ)
    }

    /** @return string[]|null ข้อความตอบกลับ */
    public function handle(array $ev): ?array
    {
        $userId = (string)($ev['source']['userId'] ?? '');
        if ($userId === '' || ($ev['source']['type'] ?? '') !== 'user') {
            return null;
        }
        if (($ev['type'] ?? '') === 'follow') {
            return ["สวัสดีค่ะ 👋 นี่คือระบบแจ้งเตือนคิว " . Yii::$app->params['hospitalName'] . "\nกดปุ่ม \"รับแจ้งเตือนทาง LINE\" ในหน้าคิวจาก QR บนใบนำทาง แล้วส่งข้อความรหัสที่ขึ้นมาได้เลยค่ะ"];
        }
        if (($ev['type'] ?? '') === 'unfollow') {
            Sub::updateAll(['status' => Sub::REVOKED], ['channel' => Sub::LINE, 'endpoint' => $userId]);
            return null;
        }
        if (($ev['type'] ?? '') !== 'message' || ($ev['message']['type'] ?? '') !== 'text') {
            return null;
        }
        $text = trim((string)$ev['message']['text']);

        if (preg_match('/^(ยกเลิก|หยุด|stop)$/iu', $text)) {
            $n = Sub::updateAll(['status' => Sub::REVOKED], ['channel' => Sub::LINE, 'endpoint' => $userId, 'status' => Sub::ACTIVE]);
            return [$n ? 'หยุดแจ้งเตือนคิวแล้วค่ะ' : 'ตอนนี้ไม่มีคิวที่แจ้งเตือนอยู่ค่ะ'];
        }

        if (preg_match('/SQ-[23456789A-HJ-NP-Z]{6}/', strtoupper($text), $m)) {
            $sub = Sub::find()->where(['link_code' => $m[0], 'channel' => Sub::LINE, 'status' => Sub::PENDING])
                ->andWhere(['>', 'expires_at', date('Y-m-d H:i:s')])->one();
            if (!$sub) {
                return ['รหัสนี้ใช้ไม่ได้หรือหมดอายุแล้วค่ะ กรุณากดปุ่มรับแจ้งเตือนทาง LINE ในหน้าคิวใหม่อีกครั้ง'];
            }
            $existing = Sub::findOne(['vn' => $sub->vn, 'channel' => Sub::LINE, 'endpoint_hash' => hash('sha256', $userId)]);
            if ($existing) {
                $existing->updateAttributes(['status' => Sub::ACTIVE, 'expires_at' => Sub::endOfToday()]);
                $sub->delete();
            } else {
                $sub->updateAttributes(['endpoint' => $userId, 'endpoint_hash' => hash('sha256', $userId), 'link_code' => null, 'status' => Sub::ACTIVE]);
            }
            $t = QueueTicket::find()->where(['vn' => $sub->vn, 'queue_date' => date('Y-m-d')])->orderBy(['id' => SORT_DESC])->one();
            $now = $t ? "\nคิวปัจจุบัน: {$t->queue_no} · {$t->getStatusLabel()}" : "\nยังไม่ได้เข้าคิว — กรุณายื่นใบนำทางที่จุดคัดกรอง";
            return ["✅ เชื่อมต่อแล้วค่ะ จะแจ้งเตือนเมื่อใกล้ถึงคิวและเมื่อถึงคิววันนี้{$now}\n(พิมพ์ \"ยกเลิก\" เพื่อหยุดแจ้งเตือน · ระบบลบการเชื่อมต่อนี้หลังสิ้นวัน)"];
        }

        return ['ระบบนี้ใช้สำหรับแจ้งเตือนคิวเท่านั้นค่ะ 🙏 หากต้องการสอบถาม กรุณาติดต่อเจ้าหน้าที่ที่จุดบริการ'];
    }
}
