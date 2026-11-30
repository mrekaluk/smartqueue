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
    public static function tableName()
    {
        return '{{%display_device}}';
    }
}
