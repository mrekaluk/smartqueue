<?php

namespace common\models;

use common\helpers\NameMasker;
use yii\db\ActiveRecord;

/**
 * สำเนาข้อมูลผู้ป่วยขั้นต่ำจาก HIS (read-only)
 *
 * @property string $hn
 * @property string|null $pname
 * @property string $fname
 * @property string|null $lname
 * @property string|null $birthdate
 */
class Patient extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%patient}}';
    }

    public function rules()
    {
        return [
            [['hn', 'fname'], 'required'],
            [['hn'], 'string', 'max' => 20],
            [['pname'], 'string', 'max' => 30],
            [['fname', 'lname'], 'string', 'max' => 100],
            [['birthdate'], 'date', 'format' => 'php:Y-m-d'],
        ];
    }

    public function getFullname(): string
    {
        return trim(($this->pname ?? '') . ' ' . $this->fname . ' ' . ($this->lname ?? ''));
    }

    /** ชื่อปิดบังสำหรับจอสาธารณะ (PDPA) เช่น "ด.ญ. ปิ*** ส***" */
    public function getDisplayName(): string
    {
        return NameMasker::mask($this->pname, $this->fname, $this->lname);
    }

    /** อายุแบบ "4 ปี 2 เดือน" */
    public function getAgeText(): string
    {
        if (!$this->birthdate) {
            return '-';
        }
        $d = (new \DateTimeImmutable($this->birthdate))->diff(new \DateTimeImmutable('today'));
        return $d->y > 0 ? "{$d->y} ปี {$d->m} เดือน" : "{$d->m} เดือน {$d->d} วัน";
    }

    public function getAgeMonths(): ?int
    {
        if (!$this->birthdate) {
            return null;
        }
        $d = (new \DateTimeImmutable($this->birthdate))->diff(new \DateTimeImmutable('today'));
        return $d->y * 12 + $d->m;
    }
}
