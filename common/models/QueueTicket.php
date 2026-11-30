<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * หนึ่งแถว = หนึ่งขั้นตอนของ Visit ที่จุดบริการหนึ่ง
 *
 * @property int $id
 * @property string $vn
 * @property string $queue_date
 * @property int $service_point_id
 * @property int|null $service_room_id
 * @property string $room_type
 * @property string $queue_no
 * @property int $step_no
 * @property int $priority
 * @property string $status
 * @property int $call_count
 * @property string|null $note
 * @property string $checkin_at
 * @property string|null $called_at
 * @property string|null $served_at
 * @property string|null $finished_at
 * @property Visit $visit
 * @property ServicePoint $servicePoint
 * @property ServiceRoom|null $room
 */
class QueueTicket extends ActiveRecord
{
    public const WAITING = 'WAITING';
    public const CALLED = 'CALLED';
    public const SERVING = 'SERVING';
    public const SKIPPED = 'SKIPPED';
    public const HOLD = 'HOLD';
    public const COMPLETED = 'COMPLETED';
    public const CANCELLED = 'CANCELLED';

    /** สถานะที่ยังไม่จบ (ใช้ตรวจสแกนซ้ำ) */
    public const ACTIVE = [self::WAITING, self::CALLED, self::SERVING, self::SKIPPED, self::HOLD];

    public const STATUS_LABELS = [
        self::WAITING => 'รอเรียก',
        self::CALLED => 'กำลังเรียก',
        self::SERVING => 'กำลังให้บริการ',
        self::SKIPPED => 'เรียกแล้วไม่มา',
        self::HOLD => 'พัก / รอผล',
        self::COMPLETED => 'เสร็จสิ้น',
        self::CANCELLED => 'ยกเลิก',
    ];

    public const PRIORITY_NORMAL = 0;
    public const PRIORITY_URGENT = 1;

    public static function tableName()
    {
        return '{{%queue_ticket}}';
    }

    public function getVisit()
    {
        return $this->hasOne(Visit::class, ['vn' => 'vn']);
    }

    public function getServicePoint()
    {
        return $this->hasOne(ServicePoint::class, ['id' => 'service_point_id']);
    }

    public function getRoom()
    {
        return $this->hasOne(ServiceRoom::class, ['id' => 'service_room_id']);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function getStatusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
