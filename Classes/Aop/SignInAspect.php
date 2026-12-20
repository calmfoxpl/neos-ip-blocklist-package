<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Aop;

use Calmfox\IpBlocklist\Service\ClientAddress;
use Calmfox\IpBlocklist\Service\Offences;
use Calmfox\IpBlocklist\Service\Rules;
use Calmfox\IpBlocklist\Service\Settings;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Aop\JoinPointInterface;
use Neos\Flow\Security\Authentication\TokenInterface;

/**
 * Watches every sign-in, whichever authentication provider checks it.
 *
 * Flow announces a successful authentication with a signal and a failed one with nothing, so
 * the failures are seen here: around each provider's authenticate(), by the status the token
 * has afterwards. "Wrong credentials" is the one that counts. "No credentials given" is every
 * ordinary page view and is not a failure.
 *
 * The same place refuses the sign-in of a blocked address before the password is even looked
 * at. The middleware already refuses the backend's pages; this covers a sign-in form anywhere
 * else on the site, and means that guessing from a blocked address tells the guesser nothing,
 * not even when the password was right.
 *
 * @Flow\Aspect
 * @Flow\Scope("singleton")
 */
class SignInAspect
{
    /**
     * @Flow\Inject
     * @var Settings
     */
    protected $settings;

    /**
     * @Flow\Inject
     * @var ClientAddress
     */
    protected $clientAddress;

    /**
     * @Flow\Inject
     * @var Rules
     */
    protected $rules;

    /**
     * @Flow\Inject
     * @var Offences
     */
    protected $offences;

    /**
     * @Flow\Around("within(Neos\Flow\Security\Authentication\AuthenticationProviderInterface) && method(.*->authenticate())")
     * @return mixed
     */
    public function watch(JoinPointInterface $joinPoint)
    {
        $token = array_values($joinPoint->getMethodArguments())[0] ?? null;
        $address = $this->clientAddress->current();
        if (!$token instanceof TokenInterface || null === $address || !$this->settings->isEnabled()) {
            return $joinPoint->getAdviceChain()->proceed($joinPoint);
        }

        $before = $token->getAuthenticationStatus();
        if (TokenInterface::AUTHENTICATION_NEEDED === $before && null !== $this->rules->current()->blocking($address, time())) {
            $token->setAuthenticationStatus(TokenInterface::WRONG_CREDENTIALS);

            return null;
        }

        $result = $joinPoint->getAdviceChain()->proceed($joinPoint);

        if (TokenInterface::WRONG_CREDENTIALS !== $before && TokenInterface::WRONG_CREDENTIALS === $token->getAuthenticationStatus()) {
            $this->offences->failedSignIn($address, self::username($token), (string) $token->getAuthenticationProviderName());
        }

        return $result;
    }

    /** The user name that was tried, where the token has one. Never the password. */
    private static function username(TokenInterface $token): string
    {
        $credentials = $token->getCredentials();
        $username = \is_array($credentials) ? ($credentials['username'] ?? '') : '';

        return \is_string($username) ? $username : '';
    }
}
