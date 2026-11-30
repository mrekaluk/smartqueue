<?php

namespace frontend\controllers;

use common\models\ServicePoint;
use yii\web\Controller;
use yii\web\ErrorAction;

/**
 * frontend เป็นส่วนสาธารณะ: จอทีวี + หน้าผู้ปกครอง (ไม่มีสมัครสมาชิก/ล็อกอิน)
 */
class SiteController extends Controller
{
    public $layout = 'bare';

    public function actions(): array
    {
        return ['error' => ['class' => ErrorAction::class]];
    }

    /** หน้ารวมลิงก์จอแสดงคิว (สำหรับตั้งค่าทีวี) */
    public function actionIndex(): string
    {
        return $this->render('index', [
            'points' => ServicePoint::find()->where(['is_active' => 1])->orderBy('sort_order')->all(),
        ]);
    }
}
