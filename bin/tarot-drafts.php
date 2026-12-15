<?php

// Optional, paid, local-only. Resume without changing any hand-edited copy.
use Symfony\Component\Dotenv\Dotenv;

if ('cli' !== PHP_SAPI) {
    exit(1);
}
$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
(new Dotenv())->bootEnv($root.'/.env');
$key = $_ENV['OPENAI_API_KEY'] ?? '';
$model = $_ENV['OPENAI_MODEL'] ?? '';
if (!$key || !$model || '--generate' !== ($argv[1] ?? '')) {
    fwrite(STDERR, "Set OPENAI_API_KEY and OPENAI_MODEL locally and use --generate (paid API).\n");
    exit(1);
}
$sources = json_decode(file_get_contents($root.'/resources/tarot/sources.json'), true, flags: JSON_THROW_ON_ERROR);
$path = $root.'/var/tarot-draft.json';
$cards = is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
foreach ($sources as $id => $source) {
    if (isset($cards[$id])) {
        continue;
    }
    $original = json_decode(file_get_contents($root.'/resources/tarot/cards.json'), true, flags: JSON_THROW_ON_ERROR);
    $name = $original[$id]['name'];
    $payload = [
        'model' => $model, 'store' => false, 'max_output_tokens' => 1000,
        'text' => ['format' => ['type' => 'json_object']],
        'instructions' => <<<'PROMPT'
            Пиши за Занималник на български, на „ти“, игриво и без предсказания.
            Входът съдържа име и английски насоки по ред за права и обърната позиция.
            Върни само JSON обект с два ключа upright и reversed, всеки с три текстови полета:
            keywords (3–5 думи, разделени със запетая), meaning (2–3 кратки изречения),
            task (едно изречение с малка задача към друг човек днес, без пари или подготовка).
            PROMPT,
        'input' => $name.' — '.implode(' / ', $source['english']),
    ];
    $curl = curl_init('https://api.openai.com/v1/responses');
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$key, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
    ]);
    $response = json_decode((string) curl_exec($curl), true);
    $draft = [];
    foreach ($response['output'] ?? [] as $item) {
        if ('message' === $item['type'] && 'completed' === $response['status']) {
            $draft = json_decode($item['content'][0]['text'] ?? '', true);
        }
    }
    $entry = ['name' => $name];
    foreach (['upright', 'reversed'] as $side) {
        foreach (['keywords', 'meaning', 'task'] as $field) {
            $value = $draft[$side][$field] ?? null;
            if (!is_string($value) || '' === trim($value)) {
                throw new RuntimeException('No valid draft for '.$id.'. Check model, key and quota.');
            }
            $entry[$side][$field] = trim($value);
        }
    }
    $cards[$id] = $entry;
    if (!file_put_contents($path.'.tmp', json_encode($cards, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n")
        || !rename($path.'.tmp', $path)) {
        throw new RuntimeException('Cannot write draft');
    }
    echo $name.PHP_EOL;
}
