<?php

namespace common\assets;

use yii\web\AssetBundle;

/**
 * ธีม Liquid Glass ใช้ร่วมกันทั้ง frontend (จอทีวี/PWA) และ backend (เจ้าหน้าที่)
 */
class LiquidAsset extends AssetBundle
{
    public $sourcePath = '@common/assets/liquid';
    public $css = [
        'css/fonts.css',   // self-hosted (ไม่พึ่ง Google Fonts)
        'css/liquid.css',
    ];
    public $js = ['js/sq.js'];
    public $depends = [FontAwesomeAsset::class];
    public $publishOptions = ['forceCopy' => YII_ENV_DEV];
}
