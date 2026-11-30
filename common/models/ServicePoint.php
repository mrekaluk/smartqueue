<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $name_en
 * @property string $prefix
 * @property string $color
 * @property int $sort_order
 * @property int $is_active
 * @property ServiceRoom[] $rooms
 */
class ServicePoint extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%service_point}}';
    }

    public function rules()
    {
        return [
            [['code', 'name', 'prefix'], 'required'],
            [['code'], 'string', 'max' => 10],
            [['code'], 'unique'],
            [['prefix'], 'string', 'length' => 1],
            [['name', 'name_en'], 'string', 'max' => 100],
            [['color'], 'string', 'max' => 20],
            [['sort_order', 'is_active'], 'integer'],
        ];
    }

    public function getRooms()
    {
        return $this->hasMany(ServiceRoom::class, ['service_point_id' => 'id'])->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC]);
    }

    public static function findByCode(string $code): ?self
    {
        return static::findOne(['code' => strtoupper($code), 'is_active' => 1]);
    }
}
