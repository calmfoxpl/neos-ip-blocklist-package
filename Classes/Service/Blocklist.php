<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Service;

use Calmfox\IpBlocklist\Core\Http\Scope;
use Calmfox\IpBlocklist\Core\Net\Address;
use Calmfox\IpBlocklist\Core\Net\Range;
use Calmfox\IpBlocklist\Core\Rules\Rule;
use Calmfox\IpBlocklist\Core\Text\PlainText;
use Calmfox\IpBlocklist\Domain\Model\Entry;
use Neos\Flow\Annotations as Flow;

/**
 * Changes to the list made by a person, in the backend or on the command line.
 *
 * What it refuses is as much the point as what it does: an address that is not one, a network
 * so wide it can only be a typo, and a block that would lock out the person adding it.
 *
 * @Flow\Scope("singleton")
 */
class Blocklist
{
    public const PROBLEM_INVALID = 'invalid';
    public const PROBLEM_TOO_WIDE = 'tooWide';
    public const PROBLEM_OWN = 'own';
    public const PROBLEM_DUPLICATE = 'duplicate';

    /** @var list<string> */
    public const PROBLEMS = [self::PROBLEM_INVALID, self::PROBLEM_TOO_WIDE, self::PROBLEM_OWN, self::PROBLEM_DUPLICATE];

    /** A year. A block or an exception meant to last longer is one that never ends. */
    public const LONGEST_MINUTES = 525600;

    /**
     * @Flow\Inject
     * @var Store
     */
    protected $store;

    /**
     * @Flow\Inject
     * @var Rules
     */
    protected $rules;

    /**
     * @param string $input an address or a network in CIDR notation, as typed
     * @param int $minutes how long it lasts; 0 never ends
     * @param Address|null $own the address of the person adding it, which a block must not cover
     * @return array{problem: string|null, network: string} the problem, or the network as it was stored
     */
    public function add(string $input, string $kind, string $scope, int $minutes, string $note, ?string $by, ?Address $own): array
    {
        $kind = Rule::ALLOW === $kind ? Rule::ALLOW : Rule::BLOCK;
        $range = Range::fromString($input);
        if (null === $range) {
            return ['problem' => self::PROBLEM_INVALID, 'network' => ''];
        }
        $network = $range->toString();
        if ($range->isTooWide()) {
            return ['problem' => self::PROBLEM_TOO_WIDE, 'network' => $network];
        }
        if (Rule::BLOCK === $kind && null !== $own && $range->contains($own)) {
            return ['problem' => self::PROBLEM_OWN, 'network' => $network];
        }

        $now = new \DateTimeImmutable();
        if ($this->store->hasActive($kind, $network, $now)) {
            return ['problem' => self::PROBLEM_DUPLICATE, 'network' => $network];
        }

        $minutes = max(0, min(self::LONGEST_MINUTES, $minutes));
        $this->store->addEntry(
            $kind,
            $network,
            Rule::ALLOW === $kind ? '' : (\in_array($scope, Scope::ALL, true) ? $scope : Scope::SITE),
            Entry::SOURCE_MANUAL,
            PlainText::line($note, 255),
            null !== $by ? PlainText::line($by, 255) : null,
            $now,
            0 === $minutes ? null : $now->modify('+' . $minutes . ' minutes'),
        );
        $this->rules->flush();

        return ['problem' => null, 'network' => $network];
    }

    /**
     * Takes one line off the list. Returns the network it was about, or null if it was gone.
     *
     * Unblocking also forgets the failed sign-ins counted against that address. Without that,
     * somebody unblocked after five wrong passwords would be blocked again by the sixth.
     */
    public function remove(string $id): ?string
    {
        $entry = $this->store->entryById($id);
        if (null === $entry) {
            return null;
        }
        $this->store->removeEntry($id);
        if (Rule::BLOCK === $entry['kind']) {
            $this->store->forgetAttempts($entry['network']);
        }
        $this->rules->flush();

        return $entry['network'];
    }

    /**
     * Lifts every block in force that covers this address or network: the way back in from the
     * command line. Returns the networks that were unblocked.
     *
     * @return list<string>|null null when the input is not an address or a network
     */
    public function unblock(string $input): ?array
    {
        $range = Range::fromString($input);
        if (null === $range) {
            return null;
        }

        $lifted = [];
        foreach ($this->store->entries(Store::VIEW_BLOCKED, new \DateTimeImmutable(), 100000) as $entry) {
            $blocked = Range::fromString($entry['network']);
            if (null !== $blocked && ($blocked->covers($range) || $range->covers($blocked))) {
                $this->store->removeEntry($entry['id']);
                $this->store->forgetAttempts($entry['network']);
                $lifted[] = $entry['network'];
            }
        }
        $this->store->forgetAttempts($range->toString());
        $this->rules->flush();

        return $lifted;
    }

    /** Forgets the failed sign-ins counted against an address without touching the list. */
    public function forget(string $subject): int
    {
        return $this->store->forgetAttempts($subject);
    }
}
