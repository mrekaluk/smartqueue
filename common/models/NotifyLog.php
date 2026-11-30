<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $subscription_id
 * @property string $dedupe_key เช่น call:15:1, near:15
 * @property string $message
 * @property string $result sent|failed
 * @property string|null $error
 * @property string $sent_at
 */
class NotifyLog extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%notify_log}}';
    }
}
