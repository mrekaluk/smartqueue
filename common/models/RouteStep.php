<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $route_id
 * @property int $step_no
 * @property int $service_point_id
 * @property string $room_type
 * @property string $label
 * @property int $is_optional
 * @property ServicePoint $servicePoint
 */
class RouteStep extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%route_step}}';
    }

    public function rules()
    {
        return [
            [['route_id', 'step_no', 'service_point_id', 'room_type', 'label'], 'required'],
            [['route_id', 'step_no', 'service_point_id', 'is_optional'], 'integer'],
            [['room_type'], 'in', 'range' => array_keys(ServiceRoom::TYPES)],
            [['label'], 'string', 'max' => 100],
        ];
    }

    public function getServicePoint()
    {
        return $this->hasOne(ServicePoint::class, ['id' => 'service_point_id']);
    }
}
