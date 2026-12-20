<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Neos\Flow\Annotations as Flow;

/**
 * One failed sign-in: where it came from, which user name was tried, and when.
 *
 * Never the password that was tried: a mistyped password is one letter away from a real one.
 * Rows are deleted after Calmfox.IpBlocklist.attempts.keepDays. Like Entry, this class only
 * declares the table; Service\Store reads and writes it.
 *
 * @Flow\Entity
 * @ORM\Table(
 *     name="calmfox_ipblocklist_attempt",
 *     indexes={
 *         @ORM\Index(name="calmfox_ipblocklist_attempt_subject", columns={"subject", "occurredat"}),
 *         @ORM\Index(name="calmfox_ipblocklist_attempt_time", columns={"occurredat"})
 *     }
 * )
 */
class Attempt
{
    /**
     * The address the attempt came from.
     *
     * @ORM\Column(type="string", length=45)
     * @var string
     */
    protected $address = '';

    /**
     * What the attempt is counted against, and what a block would cover: the address itself
     * for IPv4, the customer's network for IPv6.
     *
     * @ORM\Column(type="string", length=64)
     * @var string
     */
    protected $subject = '';

    /**
     * @ORM\Column(type="string", length=64)
     * @var string
     */
    protected $username = '';

    /**
     * @ORM\Column(type="string", length=255)
     * @var string
     */
    protected $provider = '';

    /**
     * @ORM\Column(type="datetime_immutable")
     * @var \DateTimeImmutable
     */
    protected $occurredAt;
}
