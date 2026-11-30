<?php

namespace common\helpers;

/**
 * ปิดบังชื่อผู้ป่วยบนจอสาธารณะ (PDPA): "ด.ญ. ปิยดา สุขใจ" → "ด.ญ. ปิ*** ส***"
 * ใช้ grapheme เพื่อไม่ตัดสระ/วรรณยุกต์ภาษาไทยออกจากพยัญชนะ
 */
class NameMasker
{
    public static function mask(?string $pname, ?string $fname, ?string $lname): string
    {
        $parts = [];
        if ($pname !== null && $pname !== '') {
            $parts[] = $pname;
        }
        foreach ([$fname, $lname] as $n) {
            $n = trim((string)$n);
            if ($n !== '') {
                $parts[] = self::first($n) . '***';
            }
        }
        return implode(' ', $parts);
    }

    private static function first(string $s): string
    {
        if (function_exists('grapheme_substr')) {
            $g = grapheme_substr($s, 0, 1);
            if ($g !== false) {
                return $g;
            }
        }
        // fallback: first char + following Thai combining marks
        preg_match('/^.[\x{0E31}\x{0E34}-\x{0E3A}\x{0E47}-\x{0E4E}]*/u', $s, $m);
        return $m[0] ?? mb_substr($s, 0, 1);
    }
}
