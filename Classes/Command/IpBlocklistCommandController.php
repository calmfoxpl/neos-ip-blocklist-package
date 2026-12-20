<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Command;

use Calmfox\IpBlocklist\Core\Http\Scope;
use Calmfox\IpBlocklist\Core\Rules\Rule;
use Calmfox\IpBlocklist\Service\Blocklist;
use Calmfox\IpBlocklist\Service\Offences;
use Calmfox\IpBlocklist\Service\Store;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Cli\CommandController;

/**
 * The blocklist from the command line: what is on it, adding and lifting, and the clean-up.
 *
 * It is also the way back in for somebody who is blocked and cannot reach the backend:
 * ./flow ipblocklist:unblock with their address.
 */
class IpBlocklistCommandController extends CommandController
{
    /**
     * @Flow\Inject
     * @var Store
     */
    protected $store;

    /**
     * @Flow\Inject
     * @var Blocklist
     */
    protected $blocklist;

    /**
     * @Flow\Inject
     * @var Offences
     */
    protected $offences;

    /**
     * Lists the addresses that are blocked and allowed now
     */
    public function listCommand(): void
    {
        $now = new \DateTimeImmutable();
        $rows = [];
        foreach ([Store::VIEW_BLOCKED, Store::VIEW_ALLOWED] as $view) {
            foreach ($this->store->entries($view, $now, 100000) as $entry) {
                $rows[] = [
                    $entry['network'],
                    $entry['kind'],
                    $entry['scope'],
                    $entry['automatic'] ? 'automatic' : 'manual',
                    $entry['createdAt']->format('Y-m-d H:i'),
                    null !== $entry['expiresAt'] ? $entry['expiresAt']->format('Y-m-d H:i') : 'no end date',
                    $entry['automatic'] ? $entry['note'] . ' failed sign-ins' : $entry['note'],
                ];
            }
        }
        if ([] === $rows) {
            $this->outputLine('The list is empty.');

            return;
        }
        $this->output->outputTable($rows, ['Address', 'Kind', 'Covers', 'Added', 'Since', 'Until', 'Note']);
    }

    /**
     * Blocks an address or a network
     *
     * The address is a single one (203.0.113.7) or a network in CIDR notation
     * (203.0.113.0/24, 2001:db8::/48).
     *
     * @param string $address The address or network
     * @param int $minutes How long the block lasts; 0 (the default) has no end
     * @param string $scope site (everything, the default) or login (signing in and the backend only)
     * @param string $note A note shown in the backend
     */
    public function blockCommand(string $address, int $minutes = 0, string $scope = Scope::SITE, string $note = ''): void
    {
        if (!\in_array($scope, Scope::ALL, true)) {
            $this->outputLine('<error>The scope must be one of: %s</error>', [implode(', ', Scope::ALL)]);
            $this->quit(1);
        }
        $this->add($address, Rule::BLOCK, $scope, $minutes, $note, '%s is blocked.');
    }

    /**
     * Puts an address or a network on the allowed list
     *
     * An allowed address is never blocked, neither automatically nor by a wider block.
     *
     * @param string $address The address or network
     * @param int $minutes How long it stays allowed; 0 (the default) has no end
     * @param string $note A note shown in the backend
     */
    public function allowCommand(string $address, int $minutes = 0, string $note = ''): void
    {
        $this->add($address, Rule::ALLOW, '', $minutes, $note, '%s is always let through from now on.');
    }

    /**
     * Lifts every block that covers an address
     *
     * Blocks set by hand and automatic ones alike, including a blocked network the address
     * belongs to. The failed sign-ins counted against the address are forgotten too. A web
     * server that keeps its own cache notices within a minute.
     *
     * @param string $address The address or network to unblock
     */
    public function unblockCommand(string $address): void
    {
        $lifted = $this->blocklist->unblock($address);
        if (null === $lifted) {
            $this->outputLine('<error>"%s" is not an IP address or a network.</error>', [$address]);
            $this->quit(1);
        }
        if ([] === $lifted) {
            $this->outputLine('Nothing on the list blocks %s.', [$address]);

            return;
        }
        foreach ($lifted as $network) {
            $this->outputLine('%s is no longer blocked.', [$network]);
        }
    }

    /**
     * Deletes ended blocks and failed sign-ins that are too old to matter
     *
     * Meant for cron, daily. Ended blocks are kept for automatic.memoryDays, failed sign-ins
     * for attempts.keepDays. The package also does this itself whenever it blocks an address,
     * so a site that is never attacked is the one that needs the cron entry.
     */
    public function pruneCommand(): void
    {
        $pruned = $this->offences->prune(new \DateTimeImmutable());
        $this->outputLine('%d ended blocks and %d failed sign-ins deleted.', [$pruned['entries'], $pruned['attempts']]);
    }

    private function add(string $address, string $kind, string $scope, int $minutes, string $note, string $done): void
    {
        $result = $this->blocklist->add($address, $kind, $scope, $minutes, $note, null, null);
        $problem = match ($result['problem']) {
            null => null,
            Blocklist::PROBLEM_INVALID => sprintf('"%s" is not an IP address or a network.', $address),
            Blocklist::PROBLEM_TOO_WIDE => sprintf('%s is too wide a network: the widest is /8 for IPv4 and /16 for IPv6.', $result['network']),
            Blocklist::PROBLEM_DUPLICATE => sprintf('%s is already on that list.', $result['network']),
            default => sprintf('%s could not be added.', $address),
        };
        if (null !== $problem) {
            $this->outputLine('<error>%s</error>', [$problem]);
            $this->quit(1);
        }
        $this->outputLine($done, [$result['network']]);
    }
}
