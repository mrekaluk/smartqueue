<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * เส้นทางบริการ เช่น "เด็กป่วย", "เด็กดี" — ปรับได้โดยไม่แก้โค้ด
 *
 * @property int $id
 * @property string $name
 * @property int $is_active
 * @property RouteStep[] $steps
 */
class Route extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%route}}';
    }

    public function rules()
    {
        return [
            [['name'], 'required'],
            [['name'], 'string', 'max' => 100],
            [['is_active'], 'integer'],
        ];
    }

    public function getSteps()
    {
        return $this->hasMany(RouteStep::class, ['route_id' => 'id'])->orderBy(['step_no' => SORT_ASC]);
    }
}
