<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * Audit trail ทุกการกระทำกับคิว + ใช้เป็นตัวบอก "มีการเปลี่ยนแปลง" สำหรับ realtime
 *
 * @property int $id
 * @property int $queue_ticket_id
 * @property int $service_point_id
 * @property int|null $user_id
 * @property string $action checkin|call|recall|skip|requeue|serve|hold|resume|transfer|finish|cancel
 * @property array|null $payload
 * @property string $created_at
 */
class QueueEvent extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%queue_event}}';
    }

    public function getTicket()
    {
        return $this->hasOne(QueueTicket::class, ['id' => 'queue_ticket_id']);
    }
}
