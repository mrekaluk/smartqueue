<?php

namespace common\services\his;

/**
 * ช่องทางดึงข้อมูล Visit จาก HIS (read-only) — FR-01
 * ระบบจริง: HOSxP / อื่น ๆ ทำ adapter ใหม่ที่ implements interface นี้แล้วตั้งค่าใน container
 */
interface HisAdapterInterface
{
    /**
     * @return array{vn:string,hn:string,visit_date:string,pname:?string,fname:string,lname:?string,birthdate:?string}|null
     */
    public function findVisit(string $vn): ?array;

    /** ค้น Visit วันนี้ด้วย HN (กรณีพิมพ์ HN แทนการสแกน) */
    public function findTodayVisitByHn(string $hn): ?array;
}
