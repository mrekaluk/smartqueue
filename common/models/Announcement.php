<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int|null $service_point_id
 * @property string $message
 * @property int $is_active
 * @property int $sort_order
 */
class Announcement extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%announcement}}';
    }

    public function rules()
    {
        return [
            [['message'], 'required'],
            [['message'], 'string', 'max' => 500],
            [['service_point_id', 'is_active', 'sort_order'], 'integer'],
        ];
    }
}
