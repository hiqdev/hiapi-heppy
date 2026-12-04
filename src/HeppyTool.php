<?php
/**
 * hiAPI hEPPy plugin
 *
 * @link      https://github.com/hiqdev/hiapi-heppy
 * @package   hiapi-heppy
 * @license   BSD-3-Clause
 * @copyright Copyright (c) 2017, HiQDev (http://hiqdev.com/)
 */

namespace hiapi\heppy;

use hiapi\heppy\exceptions\EppErrorException;
use hiapi\heppy\exceptions\EppReplyException;
use hiapi\heppy\exceptions\EppTransportException;
use hiapi\heppy\exceptions\InvalidCallException;
use hiapi\heppy\extensions\AbstractExtension;
use hiapi\heppy\extensions\NamestoreExtension;
use hiapi\heppy\extensions\RGPExtension;
use hiapi\heppy\extensions\FeeExtension;
use hiapi\heppy\extensions\SecDNSExtension;
use hiapi\heppy\extensions\IDNLangExtension;
use hiapi\heppy\extensions\PriceExtension;
use hiapi\heppy\extensions\ChargeExtension;
use hiapi\heppy\extensions\KeySysExtension;
use hiapi\heppy\extensions\NeulevelExtension;
use hiapi\heppy\modules\AbstractModule;
use hiapi\heppy\modules\ContactModule;
use hiapi\heppy\modules\DomainModule;
use hiapi\heppy\modules\SecDNSModule;
use hiapi\heppy\modules\HostModule;
use hiapi\heppy\module\Poll\PollModule;
use hiapi\heppy\modules\EPPModule;
use hiapi\heppy\modules\BalanceModule;

use PhpAmqpLib\Exception\AMQPNoDataException;
use PhpAmqpLib\Exception\AMQPConnectionClosedException;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Exception\AMQPChannelClosedException;
use PhpAmqpLib\Exception\AMQPIOException;
use PhpAmqpLib\Exception\AMQPSocketException;

use DateTimeImmutable;
use DateTimeZone;
use DateTime;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * hEPPy tool.
 */
class HeppyTool implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /** EPP result codes after which the session is reopened and the command retried once */
    public const RECONNECT_RESULT_CODES = ['2002', '2200', '2500', '2501', '2502'];

    /** Response keys that may hold the registry's result text, in lookup order */
    public const RESPONSE_MESSAGE_KEYS = ['msg', 'result_msg'];

    public const ERROR_KIND_KEY = '_error_kind';

    public const CONNECTION_ERROR_KIND = 'connection';

    public const NO_REPLY_MESSAGE = 'heppy gave no reply to %s within %ds';

    /** @var int seconds to wait before retrying a failed command */
    protected int $retryDelaySeconds = 5;

    private $_client;

    private $base;

    private $defaultNss = ['ns1.topdns.me', 'ns2.topdns.me'];

    private $data;

    protected $ns;

    protected $objects;

    protected $contacts = [];

    protected $timezone;

    protected $extURNNames = [
        'secDNS' => 'urn:ietf:params:xml:ns:secDNS-1.1',
        'secDNShm' => ['http://hostmaster.ua/epp/secDNS-1.1', 'hm'],
        'rgp' => 'urn:ietf:params:xml:ns:rgp-1.0',
        'launch' => 'urn:ietf:params:xml:ns:launch-1.0',
        'idn' => 'urn:ietf:params:xml:ns:idn-1.0',
        'verificationCode' => 'urn:ietf:params:xml:ns:verificationCode-1.0',
        'price' => ['urn:ar:params:xml:ns:price-1.1'],
        'charge' => ['http://www.unitedtld.com/epp/charge-1.0'],
        'fee10' => ['urn:ietf:params:xml:ns:epp:fee-1.0', 'version' => '10'],
        'fee23' => ['urn:ietf:params:xml:ns:fee-0.23','version' => '23'],
        'fee21' => ['urn:ietf:params:xml:ns:fee-0.21','version' => '21'],
        'fee23' => ['urn:ietf:params:xml:ns:fee-0.23','version' => '23'],
        'fee09' => ['urn:ietf:params:xml:ns:fee-0.9', 'version' => '09'],
        'fee08' => ['urn:ietf:params:xml:ns:fee-0.8', 'version' => '08'],
        'fee07' => ['urn:ietf:params:xml:ns:fee-0.7', 'version' => '07'],
        'fee06' => ['urn:ietf:params:xml:ns:fee-0.6', 'version' => '06'],
        'fee05' => ['urn:ietf:params:xml:ns:fee-0.5', 'version' => '05'],
        'coa' => 'urn:ietf:params:xml:ns:coa-1.0',
        'idnLang' => 'http://www.verisign.com/epp/idnLang-1.0',
        'premiumdomain' => 'http://www.verisign.com/epp/premiumdomain-1.0',
        'namestoreExt' => 'http://www.verisign-grs.com/epp/namestoreExt-1.1',
        'neulevel' => 'urn:ietf:params:xml:ns:neulevel',
        'neulevel10' => ['urn:ietf:params:xml:ns:neulevel-1.0', 'version' => '10'],
        'keysys' => 'http://www.key-systems.net/epp/keysys-1.0',
    ];

    /**
     * List of available extensions classses
     * @var array
     */
    private $extURNClasses = [
        'secDNS' => SecDNSExtension::class,
        'secDNShm' => SecDNSExtension::class,
        'rgp' => RGPExtension::class,
        'namestoreExt' => NamestoreExtension::class,
        'fee05' => FeeExtension::class,
        'fee06' => FeeExtension::class,
        'fee07' => FeeExtension::class,
        'fee08' => FeeExtension::class,
        'fee09' => FeeExtension::class,
        'fee10' => FeeExtension::class,
        'fee11' => FeeExtension::class,
        'fee21' => FeeExtension::class,
        'fee23' => FeeExtension::class,
        'charge' => ChargeExtension::class,
        'idnLang' => IDNLangExtension::class,
        'price' => PriceExtension::class,
        'keysys' => KeySysExtension::class,
        'neulevel10' => NeulevelExtension::class,
        'neulevel' => NeulevelExtension::class,
    ];

    protected $modules = [
        'domain'    => DomainModule::class,
        'domains'   => DomainModule::class,
        'contact'   => ContactModule::class,
        'contacts'  => ContactModule::class,
        'secdns'    => SecDNSModule::class,
        'secdnss'   => SecDNSModule::class,
        'host'      => HostModule::class,
        'hosts'     => HostModule::class,
        'poll'      => PollModule::class,
        'polls'     => PollModule::class,
        'epp'       => EPPModule::class,
        'balance'   => BalanceModule::class,
    ];

    /**
     * List of enabled extensions
     * @var array of AbstractExtension
     */
    private $extensions;

    /**
     * @var array
     */
    private $helloData;

    private $cache;

    public function __construct($base, $data, ?LoggerInterface $logger = null)
    {
        $this->base = $base;
        $this->data = $data;
        $this->contacts = $this->data['contacts'] ?? [];
        $this->cache = $base->getCache();
        $this->timezone = $this->data['timezone'] ?? null;
        $this->logger = $logger ?? new NullLogger();
    }

    public function __call($command, $args): array
    {
        $parts = preg_split('/(?=[A-Z])/', $command);
        $entity = reset($parts);
        $module = $this->getModule($entity);

        if (!method_exists($module, $command)) {
            throw new InvalidCallException("command `$command` not found");
        }

        return call_user_func_array([$module, $command], $args);
    }

    /**
     * @param string $name
     * @return AbstractModule
     */
    public function getModule(string $name): AbstractModule
    {
        if (empty($this->modules[$name])) {
            throw new InvalidCallException("module `$name` not found");
        }
        $module = $this->modules[$name];
        if (!is_object($module)) {
            $this->modules[$name] = $this->createModule($module);
        }

        return $this->modules[$name];
    }

    /**
     * @param string $class
     * @return AbstractModule
     */
    public function createModule(string $class): AbstractModule
    {
        return new $class($this);
    }

    /**
     * @return array
     */
    public function getDefaultNss(): array
    {
        return $this->defaultNss;
    }

    public function getRegistrar() : ?string
    {
        $registrar = $this->data['registrar'] ?? null;

        return $registrar === null ? null : (string) $registrar;
    }

    public function getContract() : ?string
    {
        return (string) $this->data['contract'];
    }

    public function getMinBalance() : ?float
    {
        return (float) $this->data['balancelimit'];
    }

    /**
     * @return string
     */
    public function getCurrency() : string
    {
        return (string) ($this->data['currency'] ?? 'USD');
    }

    /**
     * @param string
     *
     * @return [[AbstractExtension]]
     */
    public function createExtension(string $class, array $data = []): AbstractExtension
    {
        return new $class($data, $this);
    }

    /**
     * Get extensions URIs
     *
     * @param void
     * @return array
     */
    public function getExtensions(): array
    {
        $feeExts = false;
        if ($this->extensions !== null) {
            return $this->extensions;
        }

        $this->extensions = [];
        $helloData = $this->getHelloData();

        foreach ($this->extURNNames as $name => $data) {
            $urlns = is_string($data) ? $data : array_shift($data);
            $data = is_string($data) ? [$data] : $data;
            if (!isset($helloData['extURIs'])) {
                continue;
            }

            if (!in_array($urlns, $helloData['extURIs'], true)) {
                continue;
            }

            if (empty($this->extURNClasses[$name])) {
                continue;
            }

            if (strpos($name, 'fee') !== false) {
                if ($feeExts === true) {
                    continue;
                }

                $feeExts = true;

                if ($this->getSvID() === 'Verisign CTLD EPP Registration Server') {
                    continue ;
                }
            }

            $extension = $this->extURNClasses[$name];
            if (!is_object($extension)) {
                $extension = $this->createExtension($extension, $data);
            }

            $this->extensions[$name] = $extension;
        }

        return $this->extensions;
    }

    /**
     * Get objects URI
     *
     * @param void
     * @return array
     */
    public function getObjects()
    {
        if ($this->objects !== null) {
            return $this->objects;
        }

        $helloData = $this->getHelloData();
        $this->objects = $helloData['objURIs'] ?? [];

        return $this->objects;
    }

    public function getSvID(): ?string
    {
        $hello = $this->getHelloData();
        return $hello['svID'] ?? null;
    }

    public function getHelloData(): ?array
    {
        if ($this->helloData === null) {
            $this->helloData = $this->requestHello();
        }

        return $this->helloData;
    }

    private function getCacheKey(array $key): array
    {
        if (!empty($this->data['socket_path'])) {
            $key[] = $this->data['socket_path'];
        }
        if (!empty($this->data['queue'])) {
            $key[] = $this->data['queue'];
        }

        return $key;
    }

    public function requestHello(int $tries = 0): ?array
    {
        $res = $this->cache->getOrSet($this->getCacheKey(['epp:hello', $this->getRegistrar()]), function() {
            return $this->request('epp:hello', []);
        }, 60 * 60 * 24);

        // Only a greeting (it always carries svID) may stay cached: it decides the
        // extensions every request gets for a day. An error or another request's
        // reply would otherwise send everything without e.g. namestoreExt.
        if (empty($res['svID'])) {
            $this->cache->delete($this->getCacheKey(['epp:hello', $this->getRegistrar()]));
            if ($tries < 2) {
                return $this->requestHello(++$tries);
            }

            // Only identifying fields: another request's reply may carry e.g. authInfo.
            $got = is_array($res)
                ? array_intersect_key($res, array_flip(['_error', 'result_code', 'result_msg', 'clTRID', 'svTRID']))
                : $res;
            $message = 'could not get EPP greeting, got: ' . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            throw $this->isConnectionFailure($res) ? new EppTransportException($message) : new EppErrorException($message);
        }

        return $res;
    }

    /**
     * @param string $command
     * @param array $input
     * @param array $returns
     * @param array $payload
     * @return array
     */
    public function commonRequest(
        string $command,
        array $input,
        array $returns = [],
        array $payload = [],
        bool $second = false
    ): array {
        $origin = $input;
        try {
            $input = $this->applyExtensions($command, $input);
            $response = $this->request($command, $input);
        } catch (AMQPTimeoutException $e) {
            $message = sprintf(self::NO_REPLY_MESSAGE, $command, RabbitMQClient::REPLY_TIMEOUT);
            throw new EppTransportException($message, null, null, $e);
        } catch (AMQPChannelClosedException $e) {
            if ($second === true) {
                throw new EppTransportException($e->getMessage(), null, null, $e);
            }

            unset($this->_client);
            $this->_client = null;
            return $this->commonRequest($command, $origin, $returns, $payload, true);
        } catch (AMQPConnectionClosedException | AMQPIOException | AMQPSocketException $e) {
            throw new EppTransportException($e->getMessage(), null, null, $e);
        }

        if (isset($response['result_code'])) {
            $rc = substr($response['result_code'], 0, 1);
        } elseif (!empty($response['_error'])) {
            // heppy could not get a reply from the registry (timeout, dropped
            // connection, another request's reply) and says why.
            $message = 'failed heppy request: ' . $response['_error'];
            throw $this->isConnectionFailure($response) ? new EppTransportException($message) : new EppErrorException($message);
        } else {
            throw new EppTransportException('failed heppy request: no answer');
        }

        if ($rc !== '1') {
            $msg = $this->getResponseMessage($response);
            if (!empty($msg)) {
                if (in_array($response['result_code'], self::RECONNECT_RESULT_CODES, true) && $second === false) {
                    unset($this->_client);
                    $this->_client = null;
                    sleep($this->retryDelaySeconds);
                    return $this->commonRequest($command, $origin, $returns, $payload, true);
                }
                throw new EppErrorException(trim($msg . " " . ($response['result_reason'] ?? '')), (int) $response['result_code'], $response, EppReplyException::fromResponse($response));
            }

            if ($second === false) {
                sleep($this->retryDelaySeconds);
                return $this->commonRequest($command, $origin, $returns, $payload, true);
            }

            throw new EppErrorException($this->getResponseMessage($response) ?? ('failed heppy request: ' . var_export($response, true)), (int) $response['result_code'], $response, EppReplyException::fromResponse($response));
        }

        $returns = $this->addCommonResponseFields($returns);

        $res = $payload;
        foreach ($returns as $apiName => $eppName) {
            if (key_exists($eppName, $response)) {
                $res[$apiName] = $response[$eppName];
            }
        }

        return array_filter($res);
    }

    /**
     * @param array $response
     * @return string|null the registry's result text
     */
    protected function getResponseMessage(array $response): ?string
    {
        foreach (self::RESPONSE_MESSAGE_KEYS as $key) {
            if (isset($response[$key])) {
                return $response[$key];
            }
        }

        return null;
    }

    private function isConnectionFailure(mixed $response): bool
    {
        return is_array($response) && ($response[self::ERROR_KIND_KEY] ?? null) === self::CONNECTION_ERROR_KIND;
    }

    protected function applyExtensions(string $command, array $input): array
    {
        foreach ($this->getExtensions() as $extension) {
            $input = $extension->apply($command, $input);
        }

        return $input;
    }

    /**
     * @param string $command
     * @param array $data
     * @return array
     */
    public function request(string $command, array $data): array
    {
        $data['command'] = $command;

        return $this->getClient()->request($data);
    }

    /**
     * @param array $returns
     * @return array
     */
    private function addCommonResponseFields(array $returns): array
    {
        return array_merge($returns, [
            'result_msg'    => 'result_msg',
            'result_code'   => 'result_code',
            'result_lang'   => 'result_lang',
            'result_reason' => 'result_reason',
            'server_trid'   => 'svTRID',
            'client_trid'   => 'clTRID',
        ]);
    }

    /**
     * @return ClientInterface
     */
    protected function getClient(): ClientInterface
    {
        if ($this->_client === null) {
            if (!empty($this->data['socket_path'])) {
                $this->_client = new SocketClient($this->data['socket_path']);
            } else {
                $this->_client = new RabbitMQClient([
                    [
                        'host'      => $this->data['url']       ?? null,
                        'port'      => $this->data['port']      ?? 5672,
                        'user'      => $this->data['login']     ?? 'guest',
                        'password'  => $this->data['password']  ?? 'guest',
                        'vhost'     => $this->data['vhost']     ?? '/',
                    ],
                ], $this->data['queue'] ?? null);
            }
        }

        return $this->_client;
    }

    /**
     * @return \mrdpBase
     */
    public function getBase()
    {
        return $this->base;
    }

    public function getRenameDomain()
    {
        return $this->data['rename_domain'] ?? null;
    }

    /**
     * @param $client
     */
    public function setClient($client): void
    {
        $this->_client = $client;
    }

    /**
     * This method is for testing purpose only
     *
     * @param string $name
     * @param AbstractModule $module
     */
    public function setModule(string $name, AbstractModule $module): void
    {
        if (!key_exists($name, $this->modules)) {
            throw new InvalidCallException("module `$name` not found");
        }
        $this->modules[$name] = $module;
    }

    public function getContactTypes()
    {
        if (!empty($this->contacts['disabled']) && $this->contacts['disabled'] === true) {
            return [];
        }

        foreach (['registrant', 'admin', 'tech', 'billing'] as $type) {
            if (!empty($this->contacts['disabled']) && in_array($type, $this->contacts['disabled'], true)) {
                continue;
            }

            $contacts[$type] = $type;
        }

        return $contacts ?? [];
    }

    public function getDisabledWPZones(): array
    {
        if (empty($this->contacts['disabled_wp'])) {
            return [];
        }

        return $this->contacts['disabled_wp'];
    }

    public function getDateTime(string $datetime): DateTimeImmutable
    {
        if ($this->getTimeZone() === null) {
            return new DateTimeImmutable($datetime);
        }

        return DateTimeImmutable::createFromMutable(new DateTime($datetime))
            ->setTimeZone($this->getTimeZone());
    }

    public function getUTCDateTime(string $datetime): DateTimeImmutable
    {
        if ($this->getTimeZone() === null) {
            return new DateTimeImmutable($datetime);
        }

        return DateTimeImmutable::createFromMutable((new DateTime($datetime, $this->getTimeZone()))->setTimezone(new DateTimeZone('UTC')));
    }

    public function getCache()
    {
        return $this->base->getCache();
    }

    public function getLogger(): LoggerInterface
    {
        return $this->logger;
    }

    public function getTimeZone(): ?DateTimeZone
    {
        return $this->timezone !== null ? new DateTimeZone($this->timezone) : null;
    }
}
