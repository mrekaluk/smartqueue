<?php

namespace backend\controllers\admin;

use backend\components\CrudController;
use common\models\Announcement;
use common\models\ServicePoint;
use common\rbac\Rbac;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;
use yii\helpers\StringHelper;

class AnnouncementController extends CrudController
{
    public string $modelClass = Announcement::class;
    public string $permission = Rbac::ANNOUNCEMENT_MANAGE;
    public string $title = 'ประกาศบนจอทีวี';
    public string $noun = 'ประกาศ';
    public string $icon = 'bullhorn';

    public function query(): \yii\db\ActiveQuery
    {
        return Announcement::find()->with('servicePoint')->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC]);
    }

    public function newModel(): ActiveRecord
    {
        return new Announcement(['is_active' => 1, 'sort_order' => (int)Announcement::find()->max('sort_order') + 1]);
    }

    public function label(ActiveRecord $m): string
    {
        return '"' . StringHelper::truncate($m->message, 40) . '"';
    }

    public function columns(): array
    {
        return [
            ['sort_order', 'ลำดับ'],
            ['message', 'ข้อความ'],
            [fn($m) => Html::encode($m->servicePoint->name ?? 'ทุกจุด'), 'แสดงที่'],
            [fn($m) => $m->is_active ? '<span class="tag on">แสดง</span>' : '<span class="tag">ซ่อน</span>', 'สถานะ'],
        ];
    }

    public function fields(): array
    {
        return [
            'message' => ['type' => 'textarea', 'maxlength' => 500],
            'service_point_id' => ['type' => 'select', 'items' => ArrayHelper::map(ServicePoint::find()->orderBy('sort_order')->all(), 'id', 'name'), 'prompt' => 'ทุกจุด'],
            'sort_order' => ['type' => 'number', 'min' => 0],
            'is_active' => ['type' => 'checkbox'],
        ];
    }
}
