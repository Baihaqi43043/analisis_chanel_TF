<?php
$envPath = __DIR__ . '/.env';
$config  = [];

if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (strpos($line, '=') === false) continue;
        list($key, $val) = explode('=', $line, 2);
        $config[trim($key)] = trim($val, " \t\"'");
    }
}

// Defaults kalau key tidak ada di .env
$config += [
    'OHLCV_FILE'       => 'XAUUSD60.csv',
    'TRADE_FILE'       => 'Trade Emas.csv',
    'SYMBOL'           => 'XAUUSD',
    'TIMEFRAME'        => '1H',
    'FILTER_FROM_YEAR' => '2025',
    'TRADE_PAIR'       => 'ALL',
];

return $config;
