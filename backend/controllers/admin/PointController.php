<?php

namespace backend\controllers\admin;

use backend\components\CrudController;
use common\models\QueueTicket;
use common\models\RouteStep;
use common\models\ServicePoint;
use yii\db\ActiveRecord;
use yii\helpers\Html;

class PointController extends CrudController
{
    public string $modelClass = ServicePoint::class;
    public string $title = 'จุดบริการ';
    public string $noun = 'จุดบริการ';
    public string $icon = 'hospital';

    public function query(): \yii\db\ActiveQuery
    {
        return ServicePoint::find()->with('rooms')->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC]);
    }

    public function newModel(): ActiveRecord
    {
        return new ServicePoint(['is_active' => 1, 'color' => 'teal', 'sort_order' => (int)ServicePoint::find()->max('sort_order') + 1]);
    }

    public function columns(): array
    {
        return [
            [fn($m) => '<b>' . Html::encode($m->prefix) . '</b>', 'คิว'],
            ['code', 'รหัส'],
            [fn($m) => '<span class="swatch" style="background:var(--' . Html::encode($m->color) . ')"></span> ' . Html::encode($m->name)
                . ($m->name_en ? '<br><small class="muted">' . Html::encode($m->name_en) . '</small>' : ''), 'ชื่อ'],
            [fn($m) => Html::a(count($m->rooms) . ' ห้อง', ['admin/room/index', 'p' => $m->id]), 'ห้อง'],
            [fn($m) => Html::a('เปิดจอ <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>', rtrim(\Yii::$app->params['publicBaseUrl'], '/') . '/index.php?r=display/index&p=' . rawurlencode($m->code), ['target' => '_blank', 'rel' => 'noopener']), 'จอทีวี'],
            [fn($m) => $m->is_active ? '<span class="tag on">เปิด</span>' : '<span class="tag off">ปิด</span>', 'สถานะ'],
        ];
    }

    public function fields(): array
    {
        return [
            'code' => ['upper' => true, 'hint' => 'เช่น PED — ใช้ในลิงก์จอทีวี ?p=PED'],
            'prefix' => ['upper' => true, 'maxlength' => 1, 'hint' => 'อักษรหน้าเลขคิว เช่น K → K001 (ห้ามซ้ำกับจุดอื่น)'],
            'name' => [],
            'name_en' => [],
            'color' => ['type' => 'select', 'items' => ServicePoint::COLORS],
            'sort_order' => ['type' => 'number', 'min' => 0],
            'is_active' => ['type' => 'checkbox', 'hint' => 'ปิดแล้ว จอทีวีและหน้าเรียกคิวของจุดนี้จะไม่แสดง'],
        ];
    }

    public function affectedPoints(ActiveRecord $m): array
    {
        return [(int)$m->id];
    }

    public function deleteBlocker(ActiveRecord $m): ?string
    {
        if (QueueTicket::find()->where(['service_point_id' => $m->id])->exists()) {
            return 'มีประวัติคิวของจุดนี้แล้ว ให้ปิดใช้งานแทน';
        }
        if (RouteStep::find()->where(['service_point_id' => $m->id])->exists()) {
            return 'ยังอยู่ในเส้นทางบริการ ให้ลบออกจากเส้นทางก่อน';
        }
        return null;
    }
}
