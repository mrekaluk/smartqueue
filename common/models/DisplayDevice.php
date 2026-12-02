<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $service_point_id
 * @property string $device_key
 * @property string|null $name
 * @property array|null $layout_config
 * @property string|null $last_seen_at
 */
class DisplayDevice extends ActiveRecord
{
    /** โหมดเสียงที่จอรายงาน => [class ของ .tag, คำอธิบาย] */
    public const VOICE = [
        'clips' => ['on', 'ไฟล์เสียงครบ'],
        'clips+speech' => ['on', 'ไฟล์เสียง + ชื่อห้องด้วยเสียงเครื่อง'],
        'clips-number' => ['warn', 'บอกเลขคิว (ไม่มีเสียงชื่อห้อง)'],
        'speech' => ['warn', 'เสียงพูดของเครื่อง'],
        'chime' => ['off', 'ดิ๊งด่องอย่างเดียว'],
        'locked' => ['warn', 'ยังไม่ได้กด OK เปิดเสียง'],
    ];

    public static function tableName()
    {
        return '{{%display_device}}';
    }

    public function rules()
    {
        return [
            [['name'], 'trim'],
            [['service_point_id', 'name'], 'required'],
            [['service_point_id'], 'exist', 'targetClass' => ServicePoint::class, 'targetAttribute' => 'id'],
            [['name'], 'string', 'max' => 100],
            [['device_key'], 'default', 'value' => fn() => 'tv-' . bin2hex(random_bytes(6))],
            [['device_key'], 'match', 'pattern' => '/^[A-Za-z0-9_-]{3,64}$/'],
            [['device_key'], 'unique'],
        ];
    }

    public function attributeLabels()
    {
        return ['service_point_id' => 'จุดบริการ', 'name' => 'ชื่อจอ', 'device_key' => 'รหัสจอ', 'last_seen_at' => 'ออนไลน์ล่าสุด'];
    }

    public function getServicePoint()
    {
        return $this->hasOne(ServicePoint::class, ['id' => 'service_point_id']);
    }

    /** ออนไลน์ = จอดึงข้อมูลภายใน 2 นาทีที่ผ่านมา */
    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && strtotime($this->last_seen_at) > time() - 120;
    }
}
