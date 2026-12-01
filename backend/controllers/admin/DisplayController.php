<?php

namespace backend\controllers\admin;

use backend\components\CrudController;
use common\models\DisplayDevice;
use common\models\ServicePoint;
use Yii;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;

class DisplayController extends CrudController
{
    public string $modelClass = DisplayDevice::class;
    public string $title = 'จอทีวี';
    public string $noun = 'จอ';
    public string $icon = '📺';

    public function query(): \yii\db\ActiveQuery
    {
        return DisplayDevice::find()->with('servicePoint')->orderBy(['service_point_id' => SORT_ASC, 'id' => SORT_ASC]);
    }

    /** URL ที่ตั้งเป็นหน้าแรกของ Kiosk Browser บน Android TV */
    public static function tvUrl(DisplayDevice $d): string
    {
        return rtrim(Yii::$app->params['publicBaseUrl'], '/') . '/index.php?r=display/index&p=' . rawurlencode($d->servicePoint->code) . '&device=' . rawurlencode($d->device_key);
    }

    public function columns(): array
    {
        return [
            ['name', 'ชื่อจอ'],
            [fn($m) => Html::encode($m->servicePoint->name), 'จุดบริการ'],
            [fn($m) => '<code style="font-size:13px;user-select:all">' . Html::encode(self::tvUrl($m)) . '</code>', 'URL สำหรับตั้งบนทีวี'],
            [fn($m) => $m->isOnline() ? '<span class="tag on">ออนไลน์</span>'
                : ($m->last_seen_at ? '<span class="tag warn">ล่าสุด ' . Html::encode(substr($m->last_seen_at, 5, 11)) . '</span>' : '<span class="tag">ยังไม่เคยเชื่อมต่อ</span>'), 'สถานะ'],
        ];
    }

    public function fields(): array
    {
        return [
            'name' => ['placeholder' => 'เช่น จอหน้าห้องตรวจเด็ก'],
            'service_point_id' => ['type' => 'select', 'items' => ArrayHelper::map(ServicePoint::find()->orderBy('sort_order')->all(), 'id', 'name'), 'prompt' => '— เลือกจุด —'],
            'device_key' => ['type' => 'readonly', 'hint' => 'สร้างให้อัตโนมัติ ใช้ติดตามว่าจอออนไลน์อยู่หรือไม่'],
        ];
    }

    public function affectedPoints(ActiveRecord $m): array
    {
        return [];   // ไม่กระทบสิ่งที่แสดงบนจอ
    }

    protected function notifyDisplays(array $pointIds): void
    {
        // ไม่ต้องแจ้งจอ
    }
}
