<?php
/**
 * Test di BanSource (origine dei BAN). Non richiede il kernel eZ.
 * Run: docker run --rm -v "$PWD":/app -w /app php:7.4-cli php tests/test_bansource.php
 */
require_once __DIR__ . '/../classes/BanSource.php';

use Opencontent\FosHttpCache\BanSource;

$failures = 0;
$assert = function ($label, $actual, $expected) use (&$failures) {
    if ($actual === $expected) { echo "ok   $label\n"; return; }
    $failures++;
    echo "FAIL $label\n     atteso: " . var_export($expected, true) . "\n     ottenuto: " . var_export($actual, true) . "\n";
};

// cron e script
$assert('cron di PAT', BanSource::describe('cli', ['reindex_object.php', '-scidpat_backend', '--id=231'], []), 'cli reindex_object.php -scidpat_backend --id=231');
$assert('runcronjobs con parte', BanSource::describe('cli', ['runcronjobs.php', '-q', '-scomune_backend', 'frequent'], []), 'cli runcronjobs.php -scomune_backend frequent');
$assert('percorso dello script tolto', BanSource::describe('cli', ['/usr/share/nginx/html/bin/php/ezcache.php', '--clear-all'], []), 'cli ezcache.php');
$assert('argomenti non ammessi scartati', BanSource::describe('cli', ['script.php', '--token=abc123', 'segreto-lungo-0123456789abcdefghij', '--siteaccess=foo_frontend'], []), 'cli script.php --siteaccess=foo_frontend');
$assert('una sola parte di cron', BanSource::describe('cli', ['runcronjobs.php', 'frequent', 'altro'], []), 'cli runcronjobs.php frequent');
$assert('positivi solo per runcronjobs', BanSource::describe('cli', ['altro.php', 'frequent'], []), 'cli altro.php');
$assert('id non numerico scartato', BanSource::describe('cli', ['x.php', '--id=abc'], []), 'cli x.php');
$assert('senza argv', BanSource::describe('cli', [], []), 'cli cli');

// web
$assert('richiesta web con utente', BanSource::describe('fpm-fcgi', [], ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/content/action?foo=bar&token=x'], 14), 'web POST /content/action user 14');
$assert('richiesta web senza utente', BanSource::describe('fpm-fcgi', [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], null), 'web GET /');
$assert('caratteri non ASCII', BanSource::describe('fpm-fcgi', [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => "/città\r\nX-Evil: 1"], null), 'web GET /citt??__X-Evil: 1');
$assert('lunghezza massima', strlen(BanSource::describe('fpm-fcgi', [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/' . str_repeat('a', 500)], null)), 200);

// chiamanti
$trace = [
    ['class' => 'Opencontent\\FosHttpCache\\CacheInvalidator', 'function' => 'logClearAll'],
    ['class' => 'Opencontent\\FosHttpCache\\StaticCache', 'function' => 'generateCache'],
    ['class' => 'ezfIndexHomepage', 'function' => 'clearStaticCache'],
    ['class' => 'ezfIndexHomepage', 'function' => 'modify'],
    ['class' => 'eZSolr', 'function' => 'addObject'],
    ['function' => 'require'],
];
$assert('chiamanti', BanSource::callers($trace), 'ezfIndexHomepage::clearStaticCache < ezfIndexHomepage::modify < eZSolr::addObject < require');
$assert('chiamanti limitati', BanSource::callers($trace, 2), 'ezfIndexHomepage::clearStaticCache < ezfIndexHomepage::modify');

echo $failures ? "\n$failures FALLITI\n" : "\ntutti ok\n";
exit($failures ? 1 : 0);
