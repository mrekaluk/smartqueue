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
    public string $icon = 'tv';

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
            [fn($m) => '<code style="font-size:12px;user-select:all;word-break:break-all;display:block;max-width:340px">' . Html::encode(self::tvUrl($m)) . '</code>', 'URL สำหรับตั้งบนทีวี'],
            [fn($m) => self::voiceTag($m), 'เสียงเรียก'],
            [fn($m) => $m->isOnline() ? '<span class="tag on">ออนไลน์</span>'
                : ($m->last_seen_at ? '<span class="tag warn">ล่าสุด ' . Html::encode(substr($m->last_seen_at, 5, 11)) . '</span>' : '<span class="tag">ยังไม่เคยเชื่อมต่อ</span>'), 'สถานะ'],
        ];
    }

    public function notice(): ?string
    {
        $v = Yii::$container->get(\common\services\VoiceClips::class);
        if (!$v->manifest()) {
            return '<i class="fa-solid fa-volume-xmark" aria-hidden="true"></i> ยังไม่มีไฟล์เสียงเรียกคิว — รัน <code>php yii tts/build</code> (จอจะใช้เสียงพูดของเครื่อง ซึ่ง Android TV หลายรุ่นไม่มีเสียงไทย)';
        }
        $miss = $v->missingRooms();
        return $miss ? '<i class="fa-solid fa-volume-xmark" aria-hidden="true"></i> ห้องที่ยังไม่มีไฟล์เสียง: ' . Html::encode(implode(', ', $miss)) . ' — รัน <code>php yii tts/build</code> หรือวางไฟล์อัดเองใน <code>frontend/web/audio/th/custom/</code>' : null;
    }

    public const VOICE = [
        'clips' => ['on', 'ไฟล์เสียงครบ'],
        'clips+speech' => ['on', 'ไฟล์เสียง + ชื่อห้องด้วยเสียงเครื่อง'],
        'clips-number' => ['warn', 'บอกเลขคิว (ไม่มีเสียงชื่อห้อง)'],
        'speech' => ['warn', 'เสียงพูดของเครื่อง'],
        'chime' => ['off', 'ดิ๊งด่องอย่างเดียว'],
        'locked' => ['warn', 'ยังไม่ได้กด OK เปิดเสียง'],
    ];

    public static function voiceTag(DisplayDevice $d): string
    {
        $c = (array)$d->layout_config;
        if (empty($c['voice'])) {
            return '<span class="tag">ยังไม่รายงาน</span>';
        }
        [$cls, $label] = self::VOICE[$c['voice']] ?? ['', $c['voice']];
        return '<span class="tag ' . $cls . '" title="' . Html::encode(($c['ua'] ?? '') . ' · ' . ($c['screen'] ?? '') . ' · ' . ($c['reported_at'] ?? '')) . '">'
            . Html::encode($label) . '</span>' . (!empty($c['thai']) ? ' <small class="muted">มีเสียงไทยในเครื่อง</small>' : '')
            . '<br>' . Html::a('ทดสอบเสียง <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>', self::tvUrl($d) . '&test=1', ['target' => '_blank', 'rel' => 'noopener', 'style' => 'font-size:13px']);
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
