<?php

namespace frontend\controllers;

use common\helpers\QrToken;
use common\models\ServicePoint;
use common\services\BoardService;
use common\services\Realtime;
use Yii;
use yii\web\Controller;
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
        return $this->board->patient($vn) ?? ['version' => 0, 'ticket' => null, 'journey' => [], 'finished' => false, 'notFound' => true];
    }
}
