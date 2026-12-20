<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Domain\Model;

use Calmfox\IpBlocklist\Core\Rules\Rule;
use Doctrine\ORM\Mapping as ORM;
use Neos\Flow\Annotations as Flow;

/**
 * One line of the list: an address or a network that is blocked or allowed.
 *
 * This class declares the table. Rows are read and written by Service\Store with plain SQL:
 * the list is read on every request, before there is a session, and half of the writes happen
 * in a request that ends in a refused sign-in, where a block that is only saved "if Flow
 * persists at the end" is not one.
 *
 * An expired block stays in the table for a while: it is what makes the next block of the
 * same address longer (see Core\Ban\Thresholds).
 *
 * @Flow\Entity
 * @ORM\Table(
 *     name="calmfox_ipblocklist_entry",
 *     indexes={
 *         @ORM\Index(name="calmfox_ipblocklist_entry_active", columns={"expiresat"}),
 *         @ORM\Index(name="calmfox_ipblocklist_entry_network", columns={"network", "source"})
 *     }
 * )
 */
class Entry
{
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_AUTOMATIC = 'automatic';

    /**
     * "block" or "allow" (Core\Rules\Rule).
     *
     * @ORM\Column(type="string", length=16)
     * @var string
     */
    protected $kind = Rule::BLOCK;

    /**
     * The address or network as Core\Net\Range prints it.
     *
     * @ORM\Column(type="string", length=64)
     * @var string
     */
    protected $network = '';

    /**
     * "site" or "login" (Core\Http\Scope). Means nothing for an allowed address.
     *
     * @ORM\Column(type="string", length=16)
     * @var string
     */
    protected $scope = '';

    /**
     * @ORM\Column(type="string", length=16)
     * @var string
     */
    protected $source = self::SOURCE_MANUAL;

    /**
     * What the administrator wrote down, or for an automatic block the number of failed
     * sign-ins that caused it.
     *
     * @ORM\Column(type="string", length=255)
     * @var string
     */
    protected $note = '';

    /**
     * The account that added the line; null for an automatic block and for the command line.
     *
     * @ORM\Column(type="string", length=255, nullable=true)
     * @var string|null
     */
    protected $createdBy;

    /**
     * @ORM\Column(type="datetime_immutable")
     * @var \DateTimeImmutable
     */
    protected $createdAt;

    /**
     * Null never expires.
     *
     * @ORM\Column(type="datetime_immutable", nullable=true)
     * @var \DateTimeImmutable|null
     */
    protected $expiresAt;
}
