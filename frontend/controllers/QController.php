<?php

namespace frontend\controllers;

use common\helpers\QrToken;
use common\models\NotifySubscription as Sub;
use common\models\ServicePoint;
use common\models\Visit;
use common\services\BoardService;
use common\services\QueueException;
use common\services\QueueService;
use common\services\notify\LineClient;
use common\services\notify\WebPushSender;
use common\services\Realtime;
use Yii;
use yii\web\Controller;
use yii\filters\VerbFilter;
use yii\web\Response;

/**
 * หน้าผู้ปกครอง (PWA) เปิดจาก QR บนใบนำทาง — FR-07, FR-08
 * URL: index.php?r=q/view&t=<token>
 * ไม่ต้องล็อกอิน: token (HMAC) คือสิทธิ์ดูคิวของ VN นั้นเฉพาะวันนี้
 */
class QController extends Controller
{
    public $layout = 'bare';

    public function __construct($id, $module, private readonly BoardService $board, $config = [])
    {
        parent::__construct($id, $module, $config);
    }

    public function behaviors(): array
    {
        return ['verbs' => ['class' => VerbFilter::class, 'actions' => [
            'push-subscribe' => ['post'], 'push-unsubscribe' => ['post'], 'line-link' => ['post'],
        ]]];
    }

    public function actionView(string $t = '')
    {
        $vn = QrToken::verify($t);
        if ($vn === null) {
            Yii::$app->response->statusCode = 403;
            return $this->render('invalid');
        }
        return $this->render('view', ['token' => $t]);
    }

    /** ทุกจุดที่เปิดอยู่ (ผู้ป่วยย้ายจุดได้ระหว่างวัน) — สัญญาณมีแค่รหัสจุดกับเลข version ไม่มีข้อมูลผู้ป่วย */
    public static function channels(): array
    {
        return array_map([Realtime::class, 'pointChannel'], ServicePoint::find()->select('code')->where(['is_active' => 1])->column());
    }

    public function actionRtToken(string $t = '')
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        if (QrToken::verify($t) === null) {
            Yii::$app->response->statusCode = 403;
            return ['ok' => false];
        }
        return ['token' => Yii::$container->get(Realtime::class)->token(self::channels(), 6 * 3600)];
    }

    public function actionStatus(string $t = '')
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $vn = QrToken::verify($t);
        if ($vn === null) {
            Yii::$app->response->statusCode = 403;
            return ['ok' => false, 'error' => 'QR หมดอายุหรือไม่ถูกต้อง'];
        }
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        $data = $this->board->patient($vn) ?? ['version' => 0, 'ticket' => null, 'journey' => [], 'finished' => false, 'notFound' => true];
        $data['line_linked'] = Sub::findLive()->andWhere(['vn' => $vn, 'channel' => Sub::LINE])->exists();
        return $data;
    }

    /** manifest ต่อ VN: ไอคอนบนหน้าจอโฮม (จำเป็นสำหรับ Web Push บน iPhone) ต้องเปิดกลับมาที่คิวนี้ */
    public function actionManifest(string $t = '')
    {
        Yii::$app->response->format = Response::FORMAT_RAW;
        Yii::$app->response->headers->set('Content-Type', 'application/manifest+json; charset=utf-8');
        $start = QrToken::verify($t) !== null ? \yii\helpers\Url::to(['q/view', 't' => $t]) : \yii\helpers\Url::to(['site/index']);
        $base = Yii::getAlias('@web');
        return json_encode([
            'name' => 'SmartQueue คิวของฉัน',
            'short_name' => 'คิวของฉัน',
            'lang' => 'th',
            'id' => $base . '/q',
            'display' => 'standalone',
            'background_color' => '#ecfdf8',
            'theme_color' => '#0ea5a4',
            'start_url' => $start,
            'scope' => $base . '/',
            'icons' => [['src' => $base . '/images/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any']],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** บันทึก Web Push subscription ของมือถือเครื่องนี้ (ใช้ได้ถึงสิ้นวัน) */
    public function actionPushSubscribe(string $t = '')
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $vn = $this->vnOrFail($t);
        $sub = json_decode((string)Yii::$app->request->post('subscription'), true);
        $endpoint = (string)($sub['endpoint'] ?? '');
        if (!WebPushSender::isAllowedEndpoint($endpoint) || empty($sub['keys']['p256dh']) || empty($sub['keys']['auth'])) {
            return ['ok' => false, 'error' => 'อุปกรณ์นี้ส่งข้อมูลการแจ้งเตือนไม่ถูกต้อง'];
        }
        $clean = json_encode(['endpoint' => $endpoint, 'keys' => ['p256dh' => (string)$sub['keys']['p256dh'], 'auth' => (string)$sub['keys']['auth']]]);
        $hash = hash('sha256', $endpoint);
        $row = Sub::findOne(['vn' => $vn, 'channel' => Sub::WEBPUSH, 'endpoint_hash' => $hash]) ?? new Sub([
            'vn' => $vn, 'channel' => Sub::WEBPUSH, 'endpoint_hash' => $hash, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $row->setAttributes(['endpoint' => $clean, 'status' => Sub::ACTIVE, 'expires_at' => Sub::endOfToday(),
            'notify_before' => (int)(Yii::$app->params['queue.notifyBefore'] ?? 3)], false);
        $row->save(false);
        return ['ok' => true];
    }

    public function actionPushUnsubscribe(string $t = '')
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $vn = $this->vnOrFail($t);
        $hash = hash('sha256', (string)Yii::$app->request->post('endpoint'));
        Sub::updateAll(['status' => Sub::REVOKED], ['vn' => $vn, 'channel' => Sub::WEBPUSH, 'endpoint_hash' => $hash]);
        return ['ok' => true];
    }

    /** สร้างรหัสเชื่อม LINE แล้วคืนลิงก์เปิดแชท OA พร้อมข้อความรหัส */
    public function actionLineLink(string $t = '')
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $vn = $this->vnOrFail($t);
        $line = Yii::$container->get(LineClient::class);
        if (!$line || $line->basicId === '') {
            return ['ok' => false, 'error' => 'ยังไม่ได้เปิดใช้การแจ้งเตือนทาง LINE'];
        }
        $row = Sub::find()->where(['vn' => $vn, 'channel' => Sub::LINE, 'status' => Sub::PENDING])
            ->andWhere(['>', 'expires_at', date('Y-m-d H:i:s')])->one();
        if (!$row) {
            $row = new Sub([
                'vn' => $vn, 'channel' => Sub::LINE, 'status' => Sub::PENDING, 'endpoint' => '',
                'link_code' => self::linkCode(), 'expires_at' => Sub::endOfToday(), 'created_at' => date('Y-m-d H:i:s'),
                'notify_before' => (int)(Yii::$app->params['queue.notifyBefore'] ?? 3),
            ]);
            $row->save(false);
        }
        return ['ok' => true, 'url' => $line->oaMessageUrl('รับแจ้งเตือนคิว ' . $row->link_code), 'code' => $row->link_code];
    }

    /** SQ-XXXXXX ไม่มีตัวที่สับสนง่าย (0/O, 1/I) */
    public static function linkCode(): string
    {
        $abc = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        do {
            $code = 'SQ-';
            for ($i = 0; $i < 6; $i++) {
                $code .= $abc[random_int(0, strlen($abc) - 1)];
            }
        } while (Sub::find()->where(['link_code' => $code])->exists());
        return $code;
    }

    /** QR ถูกต้อง + มี Visit ในฐาน SmartQueue (ถ้ายังไม่เข้าคิว ดึงจาก HIS มาเก็บก่อน เพื่อเปิดแจ้งเตือนได้ตั้งแต่ออกจากเวชระเบียน) */
    private function vnOrFail(string $t): string
    {
        $vn = QrToken::verify($t);
        if ($vn === null) {
            throw new \yii\web\ForbiddenHttpException('QR หมดอายุหรือไม่ถูกต้อง');
        }
        if (!Visit::find()->where(['vn' => $vn])->exists()) {
            try {
                Yii::$container->get(QueueService::class)->syncVisit($vn);
            } catch (QueueException $e) {
                throw new \yii\web\ForbiddenHttpException($e->getMessage());
            }
        }
        return $vn;
    }
}
