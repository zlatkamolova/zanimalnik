<?php

// Local preparation only. Review each Commons file and its history before approval.
if ('cli' !== PHP_SAPI) {
    exit(1);
}
$root = dirname(__DIR__);
$files = json_decode(file_get_contents($root.'/resources/tarot/sources.json'), true, flags: JSON_THROW_ON_ERROR);
$dir = $root.'/public_html/images/tarot';
$download = '--download' === ($argv[1] ?? '');
if ($download && !is_dir($dir)) {
    mkdir($dir, 0755, true);
}
foreach ($files as $id => $file) {
    $name = str_replace(' ', '_', $file['commons']);
    $url = 'https://commons.wikimedia.org/wiki/File:'.rawurlencode($name);
    echo $id.' '.$url.PHP_EOL;
    if (!$download || true !== $file['verified1909']) {
        continue;
    }
    if ($file['id'] !== $id || !preg_match('/^[^\/]+\.jpe?g$/iu', $name)) {
        throw new RuntimeException('Check entry '.$id);
    }
    $target = $dir.'/'.$id.'.webp';
    if (is_file($target)) {
        continue;
    }
    $hash = md5($name);
    $curl = curl_init('https://upload.wikimedia.org/wikipedia/commons/'.$hash[0].'/'.substr($hash, 0, 2).'/'.rawurlencode($name));
    curl_setopt_array($curl, [
        CURLOPT_USERAGENT => 'ZanimalnikTarot/1.0 (https://zanimalnik.com/za-sajta)',
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 45, CURLOPT_FAILONERROR => true,
        CURLOPT_MAXFILESIZE => 25000000,
    ]);
    $jpeg = curl_exec($curl);
    $size = $jpeg ? getimagesizefromstring($jpeg) : false;
    if (!$size || IMAGETYPE_JPEG !== $size[2] || $size[1] < 600 || $size[0] >= $size[1] || $size[0] * $size[1] > 20000000) {
        throw new RuntimeException('Check original for '.$url);
    }
    $image = imagescale(imagecreatefromstring($jpeg), (int) round(600 * $size[0] / $size[1]), 600, IMG_BICUBIC);
    if (!imagewebp($image, $target.'.tmp', 88) || !filesize($target.'.tmp') || !rename($target.'.tmp', $target)) {
        throw new RuntimeException('WebP conversion failed for '.$id);
    }
    unset($image, $jpeg);
    sleep(2);
}
