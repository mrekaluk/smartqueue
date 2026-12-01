<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int|null $service_point_id
 * @property string $message
 * @property int $is_active
 * @property int $sort_order
 */
class Announcement extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%announcement}}';
    }

    public function rules()
    {
        return [
            [['message'], 'trim'],
            [['message'], 'required'],
            [['message'], 'string', 'max' => 500],
            [['service_point_id'], 'default', 'value' => null],
            [['service_point_id'], 'exist', 'targetClass' => ServicePoint::class, 'targetAttribute' => 'id', 'skipOnEmpty' => true],
            [['sort_order'], 'integer', 'min' => 0],
            [['sort_order'], 'default', 'value' => 0],
            [['is_active'], 'boolean'],
        ];
    }

    public function attributeLabels()
    {
        return ['message' => 'ข้อความประกาศ (แถบวิ่งบนจอทีวี)', 'service_point_id' => 'แสดงที่จุด', 'sort_order' => 'ลำดับ', 'is_active' => 'แสดงอยู่'];
    }

    public function getServicePoint()
    {
        return $this->hasOne(ServicePoint::class, ['id' => 'service_point_id']);
    }
}
