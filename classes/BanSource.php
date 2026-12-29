<?php

namespace Opencontent\FosHttpCache;

/**
 * Chi ha chiesto un'invalidazione di Varnish: va nell'intestazione
 * X-Ban-Source di ogni BAN (si legge su Varnish con varnishncsa, anche quando
 * l'origine è uno dei server web) e nel log degli svuotamenti totali.
 *
 * Esempi: "cli reindex_object.php -scidpat_backend --id=231",
 * "cli runcronjobs.php -sfoo_backend frequent", "web POST /content/action user 14".
 * Solo testo sicuro: nome dello script, siteaccess, id, nome della parte di cron,
 * percorso senza query string e id numerico dell'utente. Mai altri argomenti
 * (possono contenere chiavi), mai la query string, mai nomi di persone.
 */
class BanSource
{
    const MAX_LENGTH = 200;

    /**
     * @param string $sapi PHP_SAPI
     * @param array $argv
     * @param array $server $_SERVER
     * @param int|null $userId
     * @return string
     */
    public static function describe($sapi, array $argv, array $server, $userId = null)
    {
        if ($sapi === 'cli') {
            $script = basename(isset($argv[0]) ? (string)$argv[0] : 'cli');
            $parts = [$script];
            $positionalTaken = false;
            foreach (array_slice($argv, 1) as $arg) {
                $arg = (string)$arg;
                if (preg_match('/^-s[A-Za-z0-9_-]{1,60}$/', $arg)
                    || preg_match('/^--siteaccess=[A-Za-z0-9_-]{1,60}$/', $arg)
                    || preg_match('/^--id=[0-9]{1,12}$/', $arg)) {
                    $parts[] = $arg;
                } elseif ($script === 'runcronjobs.php' && !$positionalTaken && preg_match('/^[a-z][a-z0-9_]{0,40}$/', $arg)) {
                    // nome della parte di cron (frequent, infrequent, ...)
                    $parts[] = $arg;
                    $positionalTaken = true;
                }
            }
            $source = 'cli ' . implode(' ', $parts);
        } else {
            $method = isset($server['REQUEST_METHOD']) ? (string)$server['REQUEST_METHOD'] : '?';
            $path = isset($server['REQUEST_URI']) ? (string)parse_url((string)$server['REQUEST_URI'], PHP_URL_PATH) : '';
            $source = 'web ' . $method . ' ' . $path;
            if ($userId !== null) {
                $source .= ' user ' . (int)$userId;
            }
        }

        return self::clean($source);
    }

    /**
     * Chi ha chiamato lo svuotamento: classi e funzioni, dalla più vicina.
     *
     * @param array $trace debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)
     * @param int $limit
     * @return string
     */
    public static function callers(array $trace, $limit = 8)
    {
        $frames = [];
        foreach ($trace as $frame) {
            if (!isset($frame['function'])) {
                continue;
            }
            $class = isset($frame['class']) ? $frame['class'] : '';
            if (strpos($class, __NAMESPACE__ . '\\') === 0) {
                continue;
            }
            $name = ($class !== '' ? substr(strrchr('\\' . $class, '\\'), 1) . '::' : '') . $frame['function'];
            if (empty($frames) || end($frames) !== $name) {
                $frames[] = $name;
            }
            if (count($frames) >= $limit) {
                break;
            }
        }

        return self::clean(implode(' < ', $frames), 400);
    }

    /**
     * @param string $value
     * @param int $max
     * @return string ASCII stampabile, senza a capo, al massimo $max caratteri
     */
    public static function clean($value, $max = self::MAX_LENGTH)
    {
        $value = preg_replace('/[^\x20-\x7E]/', '?', (string)$value);

        return substr(trim($value), 0, $max);
    }

    /**
     * Origine del processo in corso.
     *
     * @return string
     */
    public static function current()
    {
        $userId = null;
        if (PHP_SAPI !== 'cli' && class_exists('eZUser', false)) {
            try {
                $userId = \eZUser::currentUserID();
            } catch (\Throwable $e) {
                $userId = null;
            }
        }

        return self::describe(PHP_SAPI, isset($GLOBALS['argv']) ? (array)$GLOBALS['argv'] : [], $_SERVER, $userId);
    }
}
