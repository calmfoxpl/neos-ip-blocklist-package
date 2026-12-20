<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Service;

use Calmfox\IpBlocklist\Core\Rules\Ruleset;
use Neos\Cache\Frontend\VariableFrontend;
use Neos\Flow\Annotations as Flow;
use Psr\Log\LoggerInterface;

/**
 * The list in force, for the request path: from the cache, or from the database when the cache
 * is empty or older than a minute.
 *
 * The minute is for what the cache cannot be told about. A second web server keeps its own
 * copy; a command run in another Flow context flushes another cache. Either way the list is
 * right again within a minute, and within one request after a change made on the same server.
 * Blocks that end need no refresh at all: each rule carries its end and is checked against the
 * clock when it is read.
 *
 * Whatever goes wrong here, the answer is an empty list. A missing table (the package was
 * installed and the migration has not run yet) or a database that is down must not turn into
 * an error on every page of the site because of a blocklist.
 *
 * @Flow\Scope("singleton")
 */
class Rules
{
    private const ENTRY = 'rules';
    private const SECONDS = 60;

    /**
     * Injected through Configuration/Objects.yaml.
     *
     * @var VariableFrontend
     */
    protected $cache;

    /**
     * @Flow\Inject
     * @var Store
     */
    protected $store;

    /**
     * @Flow\Inject
     * @var LoggerInterface
     */
    protected $logger;

    private ?Ruleset $current = null;

    public function current(): Ruleset
    {
        if (null !== $this->current) {
            return $this->current;
        }

        $now = time();
        try {
            $cached = $this->cache->get(self::ENTRY);
            if (\is_array($cached) && \is_int($cached['at'] ?? null) && $cached['at'] <= $now && $cached['at'] > $now - self::SECONDS) {
                return $this->current = Ruleset::fromArray($cached['rules'] ?? []);
            }
        } catch (\Throwable) {
            // an unreadable cache entry is the same as none
        }

        try {
            $rows = $this->store->activeRules((new \DateTimeImmutable())->setTimestamp($now));
        } catch (\Throwable $exception) {
            $this->logger->warning('Calmfox.IpBlocklist: the blocklist could not be read, so nothing is blocked. ' . $exception->getMessage());

            return new Ruleset();
        }

        try {
            $this->cache->set(self::ENTRY, ['at' => $now, 'rules' => $rows]);
        } catch (\Throwable) {
            // without the cache the list is read from the database on each request, which is slower and still right
        }

        return $this->current = Ruleset::fromArray($rows);
    }

    /** After every change to the list. */
    public function flush(): void
    {
        $this->current = null;
        try {
            $this->cache->remove(self::ENTRY);
        } catch (\Throwable) {
            // the copy runs out on its own within a minute
        }
    }
}
