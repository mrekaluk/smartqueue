<?php

namespace common\services\his;

use common\models\Visit;

/**
 * Adapter สำหรับพัฒนา/ทดสอบ: อ่านจากตาราง patient/visit ในฐาน SmartQueue เอง
 * (ข้อมูลตัวอย่างสร้างด้วย `php yii seed/demo`)
 */
class LocalHisAdapter implements HisAdapterInterface
{
    public function findVisit(string $vn): ?array
    {
        $v = Visit::find()->with('patient')->where(['vn' => $vn])->one();
        return $v ? self::row($v) : null;
    }

    public function findTodayVisitByHn(string $hn): ?array
    {
        $v = Visit::find()->with('patient')
            ->where(['hn' => $hn, 'visit_date' => date('Y-m-d')])
            ->orderBy(['vn' => SORT_DESC])->one();
        return $v ? self::row($v) : null;
    }

    private static function row(Visit $v): array
    {
        $p = $v->patient;
        return [
            'vn' => $v->vn,
            'hn' => $v->hn,
            'visit_date' => $v->visit_date,
            'pname' => $p?->pname,
            'fname' => $p?->fname ?? '-',
            'lname' => $p?->lname,
            'birthdate' => $p?->birthdate,
        ];
    }
}
