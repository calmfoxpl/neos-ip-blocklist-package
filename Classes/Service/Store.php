<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Service;

use Calmfox\IpBlocklist\Core\Rules\Rule;
use Calmfox\IpBlocklist\Domain\Model\Entry;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Utility\Algorithms;

/**
 * The two tables, read and written with plain SQL.
 *
 * Not through Flow's persistence, on purpose. A failed sign-in ends in a refusal, and what
 * Flow does with objects that were added during such a request is not something a block
 * should depend on; nor should saving a block flush whatever else the request left half built.
 * Each statement here is on its own and is in the database when the method returns.
 *
 * The SQL is the subset MySQL, MariaDB and PostgreSQL share. Times are written in PHP's time
 * zone, the same way Doctrine writes its datetime columns.
 *
 * @Flow\Scope("singleton")
 */
class Store
{
    public const VIEW_BLOCKED = 'blocked';
    public const VIEW_ALLOWED = 'allowed';
    public const VIEW_HISTORY = 'history';

    private const ENTRIES = 'calmfox_ipblocklist_entry';
    private const ATTEMPTS = 'calmfox_ipblocklist_attempt';
    private const TIME = 'Y-m-d H:i:s';

    /**
     * @Flow\Inject
     * @var EntityManagerInterface
     */
    protected $entityManager;

    /**
     * Every rule that is in force now, as rows for Core\Rules\Ruleset::fromArray().
     *
     * @return list<array{0: string, 1: string, 2: string, 3: int|null, 4: bool}>
     */
    public function activeRules(\DateTimeImmutable $now): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT network, kind, scope, source, expiresat FROM ' . self::ENTRIES . ' WHERE expiresat IS NULL OR expiresat > ?',
            [$now->format(self::TIME)],
        );

        return array_map(static fn (array $row): array => [
            (string) $row['network'],
            (string) $row['kind'],
            (string) $row['scope'],
            null !== $row['expiresat'] ? self::time((string) $row['expiresat'])->getTimestamp() : null,
            Entry::SOURCE_AUTOMATIC === $row['source'],
        ], $rows);
    }

    /**
     * The lines of one tab of the backend module, newest first.
     *
     * @return list<array{id: string, kind: string, network: string, scope: string, automatic: bool, note: string, createdBy: string|null, createdAt: \DateTimeImmutable, expiresAt: \DateTimeImmutable|null}>
     */
    public function entries(string $view, \DateTimeImmutable $now, int $limit = 500): array
    {
        [$where, $parameters] = self::viewCondition($view, $now);
        $sql = 'SELECT persistence_object_identifier, kind, network, scope, source, note, createdby, createdat, expiresat FROM ' . self::ENTRIES
            . ' WHERE ' . $where . ' ORDER BY createdat DESC';
        $rows = $this->connection()->fetchAllAssociative($this->limited($sql, $limit), $parameters);

        return array_map(static fn (array $row): array => self::entry($row), $rows);
    }

    /** @return array{blocked: int, allowed: int, history: int} */
    public function counts(\DateTimeImmutable $now): array
    {
        $counts = [];
        foreach ([self::VIEW_BLOCKED, self::VIEW_ALLOWED, self::VIEW_HISTORY] as $view) {
            [$where, $parameters] = self::viewCondition($view, $now);
            $counts[$view] = (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM ' . self::ENTRIES . ' WHERE ' . $where, $parameters);
        }

        return $counts;
    }

    /** @return array{id: string, kind: string, network: string, scope: string, automatic: bool, note: string, createdBy: string|null, createdAt: \DateTimeImmutable, expiresAt: \DateTimeImmutable|null}|null */
    public function entryById(string $id): ?array
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT persistence_object_identifier, kind, network, scope, source, note, createdby, createdat, expiresat FROM ' . self::ENTRIES . ' WHERE persistence_object_identifier = ?',
            [$id],
        );

        return \is_array($row) ? self::entry($row) : null;
    }

    public function hasActive(string $kind, string $network, \DateTimeImmutable $now): bool
    {
        return 0 < (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM ' . self::ENTRIES . ' WHERE kind = ? AND network = ? AND (expiresat IS NULL OR expiresat > ?)',
            [$kind, $network, $now->format(self::TIME)],
        );
    }

    public function addEntry(string $kind, string $network, string $scope, string $source, string $note, ?string $createdBy, \DateTimeImmutable $now, ?\DateTimeImmutable $expiresAt): void
    {
        $this->connection()->insert(self::ENTRIES, [
            'persistence_object_identifier' => Algorithms::generateUUID(),
            'kind' => $kind,
            'network' => $network,
            'scope' => $scope,
            'source' => $source,
            'note' => $note,
            'createdby' => $createdBy,
            'createdat' => $now->format(self::TIME),
            'expiresat' => $expiresAt?->format(self::TIME),
        ]);
    }

    public function removeEntry(string $id): void
    {
        $this->connection()->delete(self::ENTRIES, ['persistence_object_identifier' => $id]);
    }

    /** How many times this address or network was blocked automatically since then, blocks that have ended included. */
    public function automaticBlocksSince(string $network, \DateTimeImmutable $since): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM ' . self::ENTRIES . ' WHERE network = ? AND source = ? AND kind = ? AND createdat >= ?',
            [$network, Entry::SOURCE_AUTOMATIC, Rule::BLOCK, $since->format(self::TIME)],
        );
    }

    public function recordAttempt(string $address, string $subject, string $username, string $provider, \DateTimeImmutable $now): void
    {
        $this->connection()->insert(self::ATTEMPTS, [
            'persistence_object_identifier' => Algorithms::generateUUID(),
            'address' => $address,
            'subject' => $subject,
            'username' => $username,
            'provider' => $provider,
            'occurredat' => $now->format(self::TIME),
        ]);
    }

    public function failuresSince(string $subject, \DateTimeImmutable $since): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM ' . self::ATTEMPTS . ' WHERE subject = ? AND occurredat >= ?',
            [$subject, $since->format(self::TIME)],
        );
    }

    /** Forgets the failed sign-ins counted against this address or network. Returns how many there were. */
    public function forgetAttempts(string $subject): int
    {
        return (int) $this->connection()->delete(self::ATTEMPTS, ['subject' => $subject]);
    }

    /**
     * Failed sign-ins by where they came from, the latest first: how many in all, how many
     * within the window that counts towards a block, and the user names that were tried.
     *
     * @return list<array{subject: string, total: int, recent: int, latest: \DateTimeImmutable, usernames: list<string>}>
     */
    public function attemptSummary(\DateTimeImmutable $windowStart, int $limit = 100): array
    {
        $sql = 'SELECT subject, COUNT(*) AS total, SUM(CASE WHEN occurredat >= ? THEN 1 ELSE 0 END) AS recent, MAX(occurredat) AS latest FROM ' . self::ATTEMPTS
            . ' GROUP BY subject ORDER BY latest DESC';
        $rows = $this->connection()->fetchAllAssociative($this->limited($sql, $limit), [$windowStart->format(self::TIME)]);

        $summary = [];
        foreach ($rows as $row) {
            $names = $this->connection()->fetchFirstColumn(
                $this->limited('SELECT username, MAX(occurredat) AS latest FROM ' . self::ATTEMPTS . ' WHERE subject = ? GROUP BY username ORDER BY latest DESC', 5),
                [(string) $row['subject']],
            );
            $summary[] = [
                'subject' => (string) $row['subject'],
                'total' => (int) $row['total'],
                'recent' => (int) $row['recent'],
                'latest' => self::time((string) $row['latest']),
                'usernames' => array_values(array_filter(array_map('strval', $names), static fn (string $name): bool => '' !== $name)),
            ];
        }

        return $summary;
    }

    public function attemptCount(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM ' . self::ATTEMPTS);
    }

    /**
     * Deletes blocks that ended before the first moment and failed sign-ins older than the
     * second. An allowed address that has run out goes with the blocks.
     *
     * @return array{entries: int, attempts: int}
     */
    public function prune(\DateTimeImmutable $entriesEndedBefore, \DateTimeImmutable $attemptsBefore): array
    {
        return [
            'entries' => (int) $this->connection()->executeStatement('DELETE FROM ' . self::ENTRIES . ' WHERE expiresat IS NOT NULL AND expiresat < ?', [$entriesEndedBefore->format(self::TIME)]),
            'attempts' => (int) $this->connection()->executeStatement('DELETE FROM ' . self::ATTEMPTS . ' WHERE occurredat < ?', [$attemptsBefore->format(self::TIME)]),
        ];
    }

    /** @return array{0: string, 1: list<string>} */
    private static function viewCondition(string $view, \DateTimeImmutable $now): array
    {
        $time = $now->format(self::TIME);

        return match ($view) {
            self::VIEW_ALLOWED => ['kind = ? AND (expiresat IS NULL OR expiresat > ?)', [Rule::ALLOW, $time]],
            self::VIEW_HISTORY => ['expiresat IS NOT NULL AND expiresat <= ?', [$time]],
            default => ['kind = ? AND (expiresat IS NULL OR expiresat > ?)', [Rule::BLOCK, $time]],
        };
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: string, kind: string, network: string, scope: string, automatic: bool, note: string, createdBy: string|null, createdAt: \DateTimeImmutable, expiresAt: \DateTimeImmutable|null}
     */
    private static function entry(array $row): array
    {
        return [
            'id' => (string) $row['persistence_object_identifier'],
            'kind' => (string) $row['kind'],
            'network' => (string) $row['network'],
            'scope' => (string) $row['scope'],
            'automatic' => Entry::SOURCE_AUTOMATIC === $row['source'],
            'note' => (string) $row['note'],
            'createdBy' => null !== $row['createdby'] ? (string) $row['createdby'] : null,
            'createdAt' => self::time((string) $row['createdat']),
            'expiresAt' => null !== $row['expiresat'] ? self::time((string) $row['expiresat']) : null,
        ];
    }

    private static function time(string $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value);
    }

    private function limited(string $sql, int $limit): string
    {
        return $this->connection()->getDatabasePlatform()->modifyLimitQuery($sql, max(1, $limit));
    }

    private function connection(): Connection
    {
        return $this->entityManager->getConnection();
    }
}
