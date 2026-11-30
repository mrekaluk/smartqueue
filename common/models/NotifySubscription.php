<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $vn
 * @property string $channel webpush|line
 * @property string $endpoint
 * @property int $notify_before
 * @property string $expires_at
 * @property string $created_at
 */
class NotifySubscription extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%notify_subscription}}';
    }
}
