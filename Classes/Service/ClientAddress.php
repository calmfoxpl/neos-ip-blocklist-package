<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Service;

use Calmfox\IpBlocklist\Core\Net\Address;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Http\ServerRequestAttributes;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The address the current request came from, as Flow worked it out.
 *
 * Behind a proxy or a load balancer the connection comes from the proxy, and the visitor's
 * address is in a header anybody can send. Which headers to believe, and from whom, is Flow's
 * decision (Neos.Flow.http.trustedProxies), made by its TrustedProxiesMiddleware. This package
 * takes the result and never reads a forwarding header itself: a blocklist that believed
 * X-Forwarded-For from anybody could be walked around, or turned against the office, by
 * sending one.
 *
 * The middleware notes the address here, so that the part that watches sign-ins, which runs
 * deep inside Flow's security framework and has no request at hand, can ask for it.
 *
 * @Flow\Scope("singleton")
 */
class ClientAddress
{
    private ?Address $current = null;

    public function remember(ServerRequestInterface $request): ?Address
    {
        $address = $request->getAttribute(ServerRequestAttributes::CLIENT_IP);
        if (!\is_string($address) || '' === $address) {
            $address = $request->getServerParams()['REMOTE_ADDR'] ?? '';
        }

        return $this->current = \is_string($address) ? Address::fromString($address) : null;
    }

    /** Null on the command line, and for a request whose address could not be read. */
    public function current(): ?Address
    {
        return $this->current;
    }
}
