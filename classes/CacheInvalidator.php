<?php

namespace Opencontent\FosHttpCache;

use FOS\HttpCache\CacheInvalidator as FosCacheInvalidator;
use FOS\HttpCache\ProxyClient;
use FOS\HttpCache\ProxyClient\HttpDispatcher;
use FOS\HttpCache\EventListener\LogListener;
use FOS\HttpCache\Exception\ExceptionCollection;


class CacheInvalidator
{
    private static $instance;

    private $cacheInvalidator;

    private function __construct()
    {
        $servers = $this->getVarnishServers();
        $baseUri = \eZINI::instance()->variable('SiteSettings', 'SiteURL');

        (new Logger())->debug('Varnish servers: ' . implode(', ', $servers));

        $httpDispatcher = new HttpDispatcher($servers, $baseUri);
        $client = new ProxyClient\Varnish(
            $httpDispatcher,
            ['default_ban_headers' => [
                'X-Instance' => ResponseTagger::getCurrentInstanceIdentifier(),
                // chi ha chiesto il BAN: si legge su Varnish, Varnish non lo usa
                'X-Ban-Source' => BanSource::current(),
            ]]
        );
        $this->cacheInvalidator = new FosCacheInvalidator($client);

        $logListener = new LogListener(new Logger());
        $this->cacheInvalidator->getEventDispatcher()->addSubscriber($logListener);
    }

    /**
     * @return array
     */
    private function getVarnishServers()
    {
        $ini = \eZINI::instance('site.ini');

        $hostname = $ini->variable('VarnishSettings', 'VarnishHostName');
        $port = '8080';

        if ($ini->hasVariable('VarnishSettings', 'VarnishPort')) {
            $port = $ini->variable('VarnishSettings', 'VarnishPort');
        }
        if (!empty($hostname)) {
            $servers = gethostbynamel($hostname);
            if (empty($servers)) {
                \eZDebug::writeError("Function gethostbynamel on $hostname returns empty result", __METHOD__);
            } else {
                foreach ($servers as $index => $server) {
                    $servers[$index] = $server . ':' . $port;
                }
            }
        }

        if (empty($servers)) {
            $servers = $ini->variable('VarnishSettings', 'VarnishServers');
        }

        $servers = \ezpEvent::getInstance()->filter('ocfoshttpcache/varnish_server', $servers);

        return $servers;
    }

    /**
     * Riga di log per uno svuotamento totale: sito, origine e chiamanti.
     *
     * @param string $what
     */
    public static function logClearAll($what)
    {
        (new Logger())->info(sprintf(
            '%s instance=%s source="%s" callers="%s"',
            $what,
            ResponseTagger::getCurrentInstanceIdentifier(),
            BanSource::current(),
            BanSource::callers(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))
        ));
    }

    /**
     * @return FosCacheInvalidator
     */
    public static function instance()
    {
        if (self::$instance === null) {
            self::$instance = new CacheInvalidator();
            \eZExecution::addCleanupHandler(array('Opencontent\FosHttpCache\CacheInvalidator', 'flush'));
        }

        return self::$instance->cacheInvalidator;
    }

    public static function flush()
    {
        try {
            if (CacheInvalidator::instance()->flush() > 0) {
                (new Logger())->debug('Flush invalidations');
            }
        } catch (ExceptionCollection $exceptions) {
            /** @var \Exception $exception */
            foreach ($exceptions as $exception) {
                (new Logger())->error($exception->getMessage());
            }
        } catch (\Exception $exception) {
            (new Logger())->error($exception->getMessage());
        }
    }
}