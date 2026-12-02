<?php

namespace common\helpers;

use yii\helpers\Html;

/**
 * ไอคอน Font Awesome (โหลดผ่าน common\assets\FontAwesomeAsset)
 *
 *   Icon::i('bell')              → <i class="fa-solid fa-bell" aria-hidden="true"></i>
 *   Icon::i('brands:line')       → fa-brands fa-line
 *   Icon::i('tv', 'fa-fw')       → เพิ่ม class (เช่น ความกว้างคงที่ในเมนู)
 */
final class Icon
{
    public static function i(string $name, string $class = ''): string
    {
        [$style, $icon] = str_contains($name, ':') ? explode(':', $name, 2) : ['solid', $name];
        return Html::tag('i', '', [
            'class' => trim("fa-{$style} fa-{$icon} {$class}"),
            'aria-hidden' => 'true',
        ]);
    }
}
