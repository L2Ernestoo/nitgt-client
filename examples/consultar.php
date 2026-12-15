<?php

use Illuminate\Http\Client\Factory;
use Lc\Nit\NitClient;
use Lc\Nit\NitException;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
$file = dirname(__DIR__).'/.env.local';
$env = is_file($file) ? parse_ini_file($file, false, INI_SCANNER_RAW) : [];
$client = new NitClient(
    new Factory,
    getenv('NITGT_URL') ?: ($env['NITGT_URL'] ?? ''),
    getenv('NITGT_TOKEN') ?: ($env['NITGT_TOKEN'] ?? ''),
);
try {
    $result = $client->lookup($argv[1] ?? '19');
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
} catch (NitException $exception) {
    fwrite(STDERR, $exception->reason.' — '.$exception->getMessage().PHP_EOL);
    exit(1);
}
