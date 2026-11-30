<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property int $user_id
 * @property int $service_room_id
 * @property string $work_date
 * @property ServiceRoom $room
 */
class StaffAssignment extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%staff_assignment}}';
    }

    public function getRoom()
    {
        return $this->hasOne(ServiceRoom::class, ['id' => 'service_room_id']);
    }
}
