<?php

namespace backend\controllers\admin;

use backend\components\CrudController;
use common\models\QueueTicket;
use common\models\ServicePoint;
use common\models\ServiceRoom;
use Yii;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;

class RoomController extends CrudController
{
    public string $modelClass = ServiceRoom::class;
    public string $title = 'ห้องบริการ';
    public string $noun = 'ห้อง';
    public string $icon = 'door-open';

    public function query(): \yii\db\ActiveQuery
    {
        return ServiceRoom::find()->alias('r')->joinWith('servicePoint p')
            ->andFilterWhere(['r.service_point_id' => Yii::$app->request->get('p')])
            ->orderBy(['p.sort_order' => SORT_ASC, 'r.sort_order' => SORT_ASC, 'r.id' => SORT_ASC]);
    }

    public function newModel(): ActiveRecord
    {
        return new ServiceRoom(['is_open' => 1, 'service_point_id' => Yii::$app->request->get('p'), 'room_type' => 'exam', 'sort_order' => 0]);
    }

    public function label(ActiveRecord $m): string
    {
        return $m->name . ($m->servicePoint ? ' (' . $m->servicePoint->name . ')' : '');
    }

    public function columns(): array
    {
        return [
            [fn($m) => '<span class="swatch" style="background:var(--' . Html::encode($m->servicePoint->color) . ')"></span> ' . Html::encode($m->servicePoint->name), 'จุดบริการ'],
            ['code', 'รหัส'],
            ['name', 'ชื่อห้อง'],
            [fn($m) => Html::encode(ServiceRoom::TYPES[$m->room_type] ?? $m->room_type), 'ประเภท'],
            [fn($m) => $m->is_open ? '<span class="tag on">เปิด</span>' : '<span class="tag off">ปิด</span>', 'สถานะ'],
        ];
    }

    public function fields(): array
    {
        return [
            'service_point_id' => ['type' => 'select', 'items' => ArrayHelper::map(ServicePoint::find()->orderBy('sort_order')->all(), 'id', 'name'), 'prompt' => '— เลือกจุด —'],
            'code' => ['upper' => true, 'hint' => 'เช่น EX1'],
            'name' => ['hint' => 'เสียงเรียกจะอ่านชื่อนี้ เช่น "เชิญที่ ห้องตรวจ 1"'],
            'room_type' => ['type' => 'select', 'items' => ServiceRoom::TYPES,
                'hint' => 'ใช้จับคู่กับขั้นตอนในเส้นทาง: ห้องประเภทเดียวกันในจุดเดียวกันใช้คิวกลางร่วมกัน'],
            'color' => ['type' => 'select', 'items' => ServicePoint::COLORS, 'prompt' => 'ใช้สีของจุดบริการ'],
            'sort_order' => ['type' => 'number', 'min' => 0],
            'is_open' => ['type' => 'checkbox'],
        ];
    }

    /** ชื่อห้องคือคำที่เสียงเรียกอ่าน → สร้างไฟล์เสียงใหม่ทันทีถ้าเซิร์ฟเวอร์มี TTS */
    protected function afterChange(?ActiveRecord $m): void
    {
        $v = Yii::$container->get(\common\services\VoiceClips::class);
        // ยังไม่เคยรัน tts/build: สร้างครบชุด (~25 วินาที) ในคำขอเว็บจะหมดเวลา — หน้า "จอทีวี" เตือนให้รันคำสั่งแทน
        if ($v->manifest() && $v->engineAvailable()) {
            $v->build();
        }
    }

    public function deleteBlocker(ActiveRecord $m): ?string
    {
        return QueueTicket::find()->where(['service_room_id' => $m->id])->exists() ? 'มีประวัติคิวของห้องนี้แล้ว ให้ปิดห้องแทน' : null;
    }
}
