<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * ช่องทางแจ้งเตือนของ VN หนึ่ง (ใช้ได้ถึงสิ้นวัน)
 *
 * @property int $id
 * @property string $vn
 * @property string $channel webpush|line
 * @property string $status pending|active|revoked
 * @property string $endpoint webpush: subscription JSON · line: userId
 * @property string|null $endpoint_hash
 * @property string|null $link_code รหัสเชื่อม LINE (status = pending)
 * @property int $notify_before
 * @property string $expires_at
 * @property string $created_at
 */
class NotifySubscription extends ActiveRecord
{
    public const WEBPUSH = 'webpush';
    public const LINE = 'line';

    public const PENDING = 'pending';
    public const ACTIVE = 'active';
    public const REVOKED = 'revoked';

    public static function tableName()
    {
        return '{{%notify_subscription}}';
    }

    /** ใช้งานได้ตอนนี้ */
    public static function findLive()
    {
        return static::find()->where(['status' => self::ACTIVE])->andWhere(['>', 'expires_at', date('Y-m-d H:i:s')]);
    }

    public static function endOfToday(): string
    {
        return date('Y-m-d 23:59:59');
    }

    public function getVisit()
    {
        return $this->hasOne(Visit::class, ['vn' => 'vn']);
    }
}
