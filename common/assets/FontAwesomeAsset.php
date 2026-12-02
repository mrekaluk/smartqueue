<?php

namespace common\assets;

use yii\web\AssetBundle;

/**
 * ไอคอน Font Awesome Free 6.7.2 (self-hosted: จอทีวีอยู่ใน VLAN ภายในที่อาจออกอินเทอร์เน็ตไม่ได้)
 * ที่มา: npm @fortawesome/fontawesome-free 6.7.2 — เก็บเฉพาะ css + woff2 · ไอคอน CC BY 4.0, ฟอนต์ OFL 1.1, โค้ด MIT (ดู LICENSE.txt)
 *
 * ใช้: <i class="fa-solid fa-bell" aria-hidden="true"></i> หรือ common\helpers\Icon::i('bell')
 */
class FontAwesomeAsset extends AssetBundle
{
    public $sourcePath = '@common/assets/fontawesome';
    public $css = [
        'css/fontawesome.min.css',
        'css/solid.min.css',
        'css/regular.min.css',
        'css/brands.min.css',
    ];
}
