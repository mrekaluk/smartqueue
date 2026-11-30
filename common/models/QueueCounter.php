<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $service_point_id
 * @property string $queue_date
 * @property int $last_no
 */
class QueueCounter extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%queue_counter}}';
    }

    public static function primaryKey()
    {
        return ['service_point_id', 'queue_date'];
    }
}
