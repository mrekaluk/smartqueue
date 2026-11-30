<?php

namespace common\models;

use yii\db\ActiveRecord;

/**
 * @property string $vn
 * @property string $hn
 * @property int|null $route_id
 * @property string $visit_date
 * @property string|null $synced_at
 * @property Patient $patient
 * @property Route|null $route
 * @property QueueTicket[] $tickets
 */
class Visit extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%visit}}';
    }

    public function rules()
    {
        return [
            [['vn', 'hn', 'visit_date'], 'required'],
            [['vn', 'hn'], 'string', 'max' => 20],
            [['route_id'], 'integer'],
            [['visit_date', 'synced_at'], 'safe'],
        ];
    }

    public function getPatient()
    {
        return $this->hasOne(Patient::class, ['hn' => 'hn']);
    }

    public function getRoute()
    {
        return $this->hasOne(Route::class, ['id' => 'route_id']);
    }

    public function getTickets()
    {
        return $this->hasMany(QueueTicket::class, ['vn' => 'vn'])->orderBy(['id' => SORT_ASC]);
    }
}
