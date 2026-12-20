<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Http;

use Calmfox\IpBlocklist\Core\Http\Language;
use Calmfox\IpBlocklist\Core\Http\Refusal;
use Calmfox\IpBlocklist\Core\Http\Scope;
use Calmfox\IpBlocklist\Service\ClientAddress;
use Calmfox\IpBlocklist\Service\Rules;
use Calmfox\IpBlocklist\Service\Settings;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Http\Helper\RequestInformationHelper;
use Neos\Flow\I18n\Locale;
use Neos\Flow\I18n\Translator;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Refuses a request from a blocked address.
 *
 * It runs before the session, the router and everything that renders, so a refused request
 * costs one cache read and a few lines of HTML. A block of scope "site" refuses everything; a
 * block of scope "login" refuses the backend's addresses and leaves the public pages alone
 * (see Core\Http\Scope).
 *
 * The page it answers with says that the address is blocked and, for a block that ends on its
 * own, how long to wait. It does not say why, and it looks the same for every address.
 *
 * @Flow\Scope("singleton")
 */
class BlockMiddleware implements MiddlewareInterface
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
     * @var Translator
     */
    protected $translator;

    /**
     * @Flow\Inject
     * @var ResponseFactoryInterface
     */
    protected $responseFactory;

    /**
     * @Flow\Inject
     * @var StreamFactoryInterface
     */
    protected $streamFactory;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface
    {
        $address = $this->clientAddress->remember($request);
        if (null === $address || !$this->settings->isEnabled()) {
            return $next->handle($request);
        }

        $now = time();
        $rule = $this->rules->current()->blocking($address, $now);
        if (null === $rule || !Scope::refuses($rule->scope, RequestInformationHelper::getRelativeRequestPath($request), $this->settings->protectedPaths())) {
            return $next->handle($request);
        }

        $refusal = Refusal::of($rule, $now);
        $response = $this->responseFactory->createResponse($refusal->status)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex')
            ->withBody($this->streamFactory->createStream($this->page($refusal, $request->getHeaderLine('Accept-Language'))));

        return null !== $refusal->retryAfter ? $response->withHeader('Retry-After', (string) $refusal->retryAfter) : $response;
    }

    private function page(Refusal $refusal, string $acceptLanguage): string
    {
        $language = Language::pick($acceptLanguage, ['en', 'pl']);
        $title = $this->translate('refusal.title', [], $language);
        $text = $refusal->isTemporary()
            ? $this->translate('refusal.temporary', [(string) $refusal->minutes()], $language)
            : $this->translate('refusal.permanent', [], $language);

        return '<!DOCTYPE html><html lang="' . $language . '"><head><meta charset="utf-8"><meta name="robots" content="noindex">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . htmlspecialchars($title) . '</title></head>'
            . '<body style="margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center;background:#222;color:#fff;font:16px/1.5 system-ui,sans-serif">'
            . '<main style="max-width:32rem;padding:2rem"><h1 style="margin:0 0 .75rem;font-size:1.4rem">' . htmlspecialchars($title) . '</h1>'
            . '<p style="margin:0;color:#adadad">' . htmlspecialchars($text) . '</p></main></body></html>';
    }

    /** @param array<int, string> $arguments */
    private function translate(string $id, array $arguments, string $language): string
    {
        try {
            return (string) $this->translator->translateById($id, $arguments, null, new Locale($language), 'Main', 'Calmfox.IpBlocklist');
        } catch (\Throwable) {
            // the refusal matters more than its wording
            return 'Access from your address has been blocked.';
        }
    }
}
