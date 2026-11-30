<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $subscription_id
 * @property string $message
 * @property string $result
 * @property string $sent_at
 */
class NotifyLog extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%notify_log}}';
    }
}
