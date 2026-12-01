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
            [['code', 'name', 'color'], 'trim'],
            [['code'], 'filter', 'filter' => 'strtoupper'],
            [['service_point_id', 'code', 'name', 'room_type'], 'required'],
            [['service_point_id'], 'exist', 'targetClass' => ServicePoint::class, 'targetAttribute' => 'id'],
            [['sort_order'], 'integer', 'min' => 0],
            [['sort_order'], 'default', 'value' => 0],
            [['is_open'], 'boolean'],
            [['room_type'], 'in', 'range' => array_keys(self::TYPES)],
            [['code'], 'string', 'max' => 20],
            [['code'], 'match', 'pattern' => '/^[A-Z0-9_]+$/', 'message' => 'ใช้ได้เฉพาะ A-Z 0-9 _'],
            [['code'], 'unique', 'targetAttribute' => ['service_point_id', 'code'], 'message' => 'รหัสห้องนี้มีแล้วในจุดนี้'],
            [['color'], 'in', 'range' => array_keys(ServicePoint::COLORS), 'skipOnEmpty' => true],
            [['color'], 'default', 'value' => null],
            [['name'], 'string', 'max' => 100],
        ];
    }

    public function attributeLabels()
    {
        return ['service_point_id' => 'จุดบริการ', 'code' => 'รหัสห้อง', 'name' => 'ชื่อห้อง (แสดงบนจอ/เสียงเรียก)',
            'room_type' => 'ประเภทห้อง', 'color' => 'สี', 'sort_order' => 'ลำดับ', 'is_open' => 'เปิดให้บริการ'];
    }

    public function getServicePoint()
    {
        return $this->hasOne(ServicePoint::class, ['id' => 'service_point_id']);
    }
}
