<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Service;

use Calmfox\IpBlocklist\Core\Net\Address;
use Calmfox\IpBlocklist\Core\Net\Range;
use Calmfox\IpBlocklist\Core\Rules\Rule;
use Calmfox\IpBlocklist\Core\Text\PlainText;
use Calmfox\IpBlocklist\Domain\Model\Entry;
use Neos\Flow\Annotations as Flow;
use Psr\Log\LoggerInterface;

/**
 * The automatic part: counts failed sign-ins per address and blocks the address when there
 * are too many.
 *
 * Other packages can report a failure of their own here (a wrong one-time code, say) with
 * failedSignIn(); it is counted like a wrong password.
 *
 * A successful sign-in does not reset the count. If it did, anybody with one working account,
 * however small, could sign in between guesses at somebody else's and never be counted. The
 * count empties on its own when the window has passed.
 *
 * @Flow\Scope("singleton")
 */
class Offences
{
    /**
     * @Flow\Inject
     * @var Settings
     */
    protected $settings;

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
     * @Flow\Inject
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * What failures from this address are counted against, and what a block would cover: the
     * address itself for IPv4; for IPv6 the customer's network, because one customer has
     * billions of addresses to guess from.
     */
    public function subject(Address $address): Range
    {
        return 6 === $address->version() ? Range::around($address, $this->settings->ipv6Prefix()) : Range::single($address);
    }

    /**
     * Notes one failed sign-in and blocks the address if that was one too many.
     *
     * @return bool whether the address was blocked just now
     */
    public function failedSignIn(Address $address, string $username, string $provider): bool
    {
        if (!$this->settings->isEnabled() || !$this->settings->watches($provider)) {
            return false;
        }

        try {
            return $this->count($address, $username, $provider);
        } catch (\Throwable $exception) {
            // a blocklist that cannot write must not turn a wrong password into an error page
            $this->logger->warning('Calmfox.IpBlocklist: a failed sign-in could not be recorded. ' . $exception->getMessage());

            return false;
        }
    }

    private function count(Address $address, string $username, string $provider): bool
    {
        $now = new \DateTimeImmutable();
        $subject = $this->subject($address)->toString();
        $this->store->recordAttempt($address->toString(), $subject, PlainText::line($username, 64), PlainText::line($provider, 255), $now);

        if (!$this->settings->isAutomatic()) {
            return false;
        }
        if ($this->settings->skipsInternal() && $address->isInternal()) {
            return false;
        }
        $ruleset = $this->rules->current();
        if ($ruleset->isAllowed($address, $now->getTimestamp()) || null !== $ruleset->blocking($address, $now->getTimestamp())) {
            // an allowed address is never blocked; a blocked one is not blocked twice
            return false;
        }

        $thresholds = $this->settings->thresholds();
        $failures = $this->store->failuresSince($subject, $now->setTimestamp($thresholds->windowStart($now->getTimestamp())));
        if (!$thresholds->isReached($failures)) {
            return false;
        }

        $earlier = $this->store->automaticBlocksSince($subject, $now->setTimestamp($thresholds->memoryStart($now->getTimestamp())));
        $expiry = $thresholds->expiry($now->getTimestamp(), $earlier);
        $this->store->addEntry(
            Rule::BLOCK,
            $subject,
            $this->settings->automaticScope(),
            Entry::SOURCE_AUTOMATIC,
            // the number of failures, which the backend turns into a sentence in the reader's language
            (string) $failures,
            null,
            $now,
            null !== $expiry ? $now->setTimestamp($expiry) : null,
        );
        $this->rules->flush();
        $this->logger->notice(sprintf('Calmfox.IpBlocklist: %s blocked after %d failed sign-ins (%s).', $subject, $failures, null !== $expiry ? 'for ' . $thresholds->minutesFor($earlier) . ' minutes' : 'until somebody unblocks it'));

        // the moment a block is added is as good as any to forget what is too old to matter
        $this->prune($now);

        return true;
    }

    /**
     * Deletes blocks that ended longer ago than they are remembered for, and failed sign-ins
     * older than they are kept.
     *
     * @return array{entries: int, attempts: int}
     */
    public function prune(\DateTimeImmutable $now): array
    {
        $thresholds = $this->settings->thresholds();
        $pruned = $this->store->prune(
            $now->setTimestamp($thresholds->memoryStart($now->getTimestamp())),
            $now->modify('-' . $this->settings->keepDays() . ' days'),
        );
        $this->rules->flush();

        return $pruned;
    }
}
