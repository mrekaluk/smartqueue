<?php

namespace frontend\controllers;

use common\models\DisplayDevice;
use common\models\ServicePoint;
use common\services\BoardService;
use common\services\Realtime;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * จอแสดงคิว Android TV (Full HD 1920×1080) — FR-06
 * URL: index.php?r=display/index&p=PED   (ตั้งเป็นหน้าแรกของ Kiosk Browser)
 */
class DisplayController extends Controller
{
    public $layout = 'bare';

    public function __construct($id, $module, private readonly BoardService $board, $config = [])
    {
        parent::__construct($id, $module, $config);
    }

    public function actionIndex(string $p, ?string $device = null)
    {
        $point = $this->findPoint($p);
        if ($device) {
            DisplayDevice::updateAll(['last_seen_at' => date('Y-m-d H:i:s')], ['device_key' => $device]);
        }
        return $this->render('index', ['point' => $point, 'device' => $device]);
    }

    public function actionData(string $p, ?string $device = null)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        if ($device) {
            // heartbeat: ใช้แสดงสถานะ "ออนไลน์" ในหน้าตั้งค่าจอทีวี (เขียนไม่เกินนาทีละครั้ง)
            DisplayDevice::updateAll(['last_seen_at' => date('Y-m-d H:i:s')], ['and',
                ['device_key' => $device],
                ['or', ['last_seen_at' => null], ['<', 'last_seen_at', date('Y-m-d H:i:s', time() - 60)]]]);
        }
        return $this->board->display($this->findPoint($p));
    }

    /** ต่ออายุ connection token ของ Centrifugo (centrifuge-js เรียกเองก่อนหมดอายุ) */
    public function actionRtToken(string $p)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $point = $this->findPoint($p);
        return ['token' => Yii::$container->get(Realtime::class)->token([Realtime::pointChannel($point->code)])];
    }

    private function findPoint(string $code): ServicePoint
    {
        return ServicePoint::findByCode($code) ?? throw new NotFoundHttpException('ไม่พบจุดบริการ ' . $code);
    }
}
