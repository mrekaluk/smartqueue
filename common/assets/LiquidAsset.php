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
        'https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&family=Sarabun:wght@400;500;600;700&display=swap',
        'css/liquid.css',
    ];
    public $js = ['js/sq.js'];
    public $publishOptions = ['forceCopy' => YII_ENV_DEV];
}
