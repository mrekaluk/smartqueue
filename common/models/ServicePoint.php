<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $name_en
 * @property string $prefix
 * @property string $color
 * @property int $sort_order
 * @property int $is_active
 * @property ServiceRoom[] $rooms
 */
class ServicePoint extends ActiveRecord
{
    /** สีของธีม (CSS class c-<ชื่อ>) — ใช้ร่วมกับห้องบริการ */
    public const COLORS = [
        'teal' => 'เขียวอมฟ้า', 'sky' => 'ฟ้า', 'green' => 'เขียว', 'pink' => 'ชมพู', 'amber' => 'ส้ม', 'violet' => 'ม่วง',
    ];

    public static function tableName()
    {
        return '{{%service_point}}';
    }

    public function rules()
    {
        return [
            [['code', 'prefix', 'name', 'name_en', 'color'], 'trim'],
            [['code', 'prefix'], 'filter', 'filter' => 'strtoupper'],
            [['code', 'name', 'prefix'], 'required'],
            [['code'], 'string', 'max' => 10],
            [['code'], 'match', 'pattern' => '/^[A-Z0-9_]+$/', 'message' => 'ใช้ได้เฉพาะ A-Z 0-9 _ (ใช้ใน URL จอทีวี)'],
            [['code'], 'unique', 'message' => 'รหัสนี้มีแล้ว'],
            [['prefix'], 'match', 'pattern' => '/^[A-Z]$/', 'message' => 'ตัวอักษรภาษาอังกฤษ 1 ตัว'],
            [['prefix'], 'unique', 'message' => 'อักษรนำหน้าคิวนี้ใช้กับจุดอื่นแล้ว (เลขคิวบนจอจะชนกัน)'],
            [['name', 'name_en'], 'string', 'max' => 100],
            [['color'], 'in', 'range' => array_keys(self::COLORS)],
            [['sort_order'], 'integer', 'min' => 0],
            [['sort_order'], 'default', 'value' => 0],
            [['is_active'], 'boolean'],
        ];
    }

    public function attributeLabels()
    {
        return ['code' => 'รหัสจุด', 'name' => 'ชื่อจุดบริการ', 'name_en' => 'ชื่อภาษาอังกฤษ', 'prefix' => 'อักษรนำหน้าคิว',
            'color' => 'สี', 'sort_order' => 'ลำดับ', 'is_active' => 'เปิดใช้งาน'];
    }

    public function getRooms()
    {
        return $this->hasMany(ServiceRoom::class, ['service_point_id' => 'id'])->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC]);
    }

    public static function findByCode(string $code): ?self
    {
        return static::findOne(['code' => strtoupper($code), 'is_active' => 1]);
    }
}
