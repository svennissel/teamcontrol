<?php

namespace Tests;

use PHPUnit\Framework\TestCase;

class AssetsTest extends TestCase
{
    public function testAssetUrlHaengtPruefwertDesInhaltsAn()
    {
        $expected = substr(md5_file(__DIR__ . '/../public/css/style.css'), 0, 8);

        $this->assertSame('css/style.css?v=' . $expected, assetUrl('css/style.css'));
    }

    public function testAssetUrlIgnoriertFuehrendenSchraegstrichBeimDateizugriff()
    {
        $this->assertMatchesRegularExpression('#^/js/qrcode\.min\.js\?v=[0-9a-f]{8}$#', assetUrl('/js/qrcode.min.js'));
    }

    public function testAssetUrlLaesstFehlendeDateiUnveraendert()
    {
        $this->assertSame('css/gibt-es-nicht.css', assetUrl('css/gibt-es-nicht.css'));
    }
}
