<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $service_point_id
 * @property string $code
 * @property string $name
 * @property string $room_type screen|exam|vaccine|cashier
 * @property string|null $color
 * @property int $sort_order
 * @property int $is_open
 * @property ServicePoint $servicePoint
 */
class ServiceRoom extends ActiveRecord
{
    public const TYPES = [
        'screen' => 'คัดกรอง',
        'exam' => 'ห้องตรวจ',
        'vaccine' => 'ฉีดวัคซีน',
        'cashier' => 'ช่องการเงิน',
    ];

    public static function tableName()
    {
        return '{{%service_room}}';
    }

    public function rules()
    {
        return [
            [['service_point_id', 'code', 'name', 'room_type'], 'required'],
            [['service_point_id', 'sort_order', 'is_open'], 'integer'],
            [['room_type'], 'in', 'range' => array_keys(self::TYPES)],
            [['code', 'color'], 'string', 'max' => 20],
            [['name'], 'string', 'max' => 100],
        ];
    }

    public function getServicePoint()
    {
        return $this->hasOne(ServicePoint::class, ['id' => 'service_point_id']);
    }
}
