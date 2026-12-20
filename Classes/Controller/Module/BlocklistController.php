<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Controller\Module;

use Calmfox\IpBlocklist\Core\Http\Scope;
use Calmfox\IpBlocklist\Core\Net\Address;
use Calmfox\IpBlocklist\Core\Rules\Rule;
use Calmfox\IpBlocklist\Service\Assets;
use Calmfox\IpBlocklist\Service\Blocklist;
use Calmfox\IpBlocklist\Service\ClientAddress;
use Calmfox\IpBlocklist\Service\Rules;
use Calmfox\IpBlocklist\Service\Settings;
use Calmfox\IpBlocklist\Service\Store;
use Neos\Error\Messages\Message;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\I18n\Translator;
use Neos\Flow\Mvc\View\ViewInterface;
use Neos\Flow\Security\Authorization\PrivilegeManagerInterface;
use Neos\Flow\Security\Context as SecurityContext;
use Neos\Neos\Controller\Module\AbstractModuleController;

/**
 * Administration → IP blocklist: what is blocked and until when, what is always let through,
 * where the failed sign-ins come from, and the form that adds a line.
 *
 * The page also says under which address the site sees the person looking at it. That is the
 * one fact that tells whether the site knows its visitors apart at all: behind a proxy that
 * Flow has not been told about, everybody arrives from the proxy's address.
 */
class BlocklistController extends AbstractModuleController
{
    public const VIEW_ATTEMPTS = 'attempts';

    /** @var list<string> */
    public const VIEWS = [Store::VIEW_BLOCKED, Store::VIEW_ALLOWED, self::VIEW_ATTEMPTS, Store::VIEW_HISTORY];

    /** The lengths the form offers, in minutes: an hour, a day, a week, thirty days, and no end. */
    public const DURATIONS = [60, 1440, 10080, 43200, 0];

    /**
     * @Flow\Inject
     * @var Settings
     */
    protected $blocklistSettings;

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
     * @var Rules
     */
    protected $rules;

    /**
     * @Flow\Inject
     * @var ClientAddress
     */
    protected $clientAddress;

    /**
     * @Flow\Inject
     * @var PrivilegeManagerInterface
     */
    protected $privilegeManager;

    /**
     * @Flow\Inject
     * @var SecurityContext
     */
    protected $securityContext;

    /**
     * @Flow\Inject
     * @var Translator
     */
    protected $translator;

    /**
     * @Flow\Inject
     * @var Assets
     */
    protected $assets;

    protected function initializeView(ViewInterface $view)
    {
        parent::initializeView($view);
        $view->assignMultiple([
            'moduleStylesheetUri' => $this->assets->uri('Styles/Module.css'),
            'moduleScriptUri' => $this->assets->uri('Scripts/Module.js'),
            'mayManage' => $this->privilegeManager->isPrivilegeTargetGranted('Calmfox.IpBlocklist:Manage'),
        ]);
    }

    public function indexAction(string $view = Store::VIEW_BLOCKED): void
    {
        $view = \in_array($view, self::VIEWS, true) ? $view : Store::VIEW_BLOCKED;
        $now = new \DateTimeImmutable();
        $thresholds = $this->blocklistSettings->thresholds();
        $own = $this->clientAddress->current();

        $counts = $this->store->counts($now) + [self::VIEW_ATTEMPTS => $this->store->attemptCount()];
        $tabs = [];
        foreach (self::VIEWS as $name) {
            $tabs[] = ['name' => $name, 'count' => $counts[$name], 'active' => $name === $view];
        }

        $this->view->assignMultiple([
            'view' => $view,
            'tabs' => $tabs,
            'enabled' => $this->blocklistSettings->isEnabled(),
            'automatic' => $this->blocklistSettings->isAutomatic(),
            'attempts' => $thresholds->attempts(),
            'windowMinutes' => $thresholds->windowMinutes(),
            'banSteps' => implode(', ', array_map(fn (int $minutes): string => $this->duration($minutes), $thresholds->banMinutes())),
            'automaticScope' => $this->blocklistSettings->automaticScope(),
            'ownAddress' => $own?->toString(),
            'ownIsInternal' => null !== $own && $own->isInternal(),
            'skipsInternal' => $this->blocklistSettings->skipsInternal(),
            'kinds' => [Rule::BLOCK => $this->translate('kind.block'), Rule::ALLOW => $this->translate('kind.allow')],
            'scopes' => [Scope::SITE => $this->translate('scope.site'), Scope::LOGIN => $this->translate('scope.login')],
            'durations' => array_combine(self::DURATIONS, array_map(fn (int $minutes): string => $this->duration($minutes), self::DURATIONS)),
            'confirmRemove' => $this->translate(Store::VIEW_ALLOWED === $view ? 'entry.remove.confirm.allow' : 'entry.remove.confirm.block'),
            'entries' => self::VIEW_ATTEMPTS === $view ? [] : array_map(fn (array $entry): array => $this->row($entry), $this->store->entries($view, $now)),
            'sources' => self::VIEW_ATTEMPTS === $view ? $this->sources($now) : [],
            'keepDays' => $this->blocklistSettings->keepDays(),
            'memoryDays' => $thresholds->memoryDays(),
        ]);
    }

    public function addAction(string $address = '', string $kind = Rule::BLOCK, string $scope = Scope::SITE, int $minutes = 0, string $note = '', string $view = ''): void
    {
        $result = $this->blocklist->add($address, $kind, $scope, $minutes, $note, $this->account(), $this->clientAddress->current());
        $allow = Rule::ALLOW === $kind;

        if (null !== $result['problem']) {
            $this->flash('problem.' . $result['problem'], ['' !== $result['network'] ? $result['network'] : trim($address)], Message::SEVERITY_ERROR);
            $this->redirect('index', null, null, ['view' => '' !== $view ? $view : ($allow ? Store::VIEW_ALLOWED : Store::VIEW_BLOCKED)]);
        }

        $this->flash($allow ? 'flash.allowed' : 'flash.blocked', [$result['network']]);
        $this->redirect('index', null, null, ['view' => $allow ? Store::VIEW_ALLOWED : Store::VIEW_BLOCKED]);
    }

    public function removeAction(string $entry, string $view = Store::VIEW_BLOCKED): void
    {
        $network = $this->blocklist->remove($entry);
        if (null === $network) {
            $this->flash('flash.gone', [], Message::SEVERITY_NOTICE);
        } else {
            $this->flash(Store::VIEW_ALLOWED === $view ? 'flash.removed.allow' : 'flash.removed.block', [$network]);
        }
        $this->redirect('index', null, null, ['view' => \in_array($view, self::VIEWS, true) ? $view : Store::VIEW_BLOCKED]);
    }

    /** Forgets the failed sign-ins counted against one address, so that it starts from nothing. */
    public function forgetAction(string $subject): void
    {
        $this->blocklist->forget($subject);
        $this->flash('flash.forgotten', [$subject]);
        $this->redirect('index', null, null, ['view' => self::VIEW_ATTEMPTS]);
    }

    /**
     * One line of the list as the template shows it.
     *
     * @param array{id: string, kind: string, network: string, scope: string, automatic: bool, note: string, createdBy: string|null, createdAt: \DateTimeImmutable, expiresAt: \DateTimeImmutable|null} $entry
     * @return array<string, mixed>
     */
    private function row(array $entry): array
    {
        // an automatic block keeps the number of failures as its note; here it becomes a sentence
        $note = $entry['automatic'] ? $this->translate('entry.note.automatic', [$entry['note']]) : $entry['note'];

        return $entry + [
            'isBlock' => Rule::BLOCK === $entry['kind'],
            'scopeLabel' => \in_array($entry['scope'], Scope::ALL, true) ? $this->translate('scope.short.' . $entry['scope']) : '',
            'text' => $note,
        ];
    }

    /**
     * Where the failed sign-ins come from, each with what the list says about it now.
     *
     * @return list<array<string, mixed>>
     */
    private function sources(\DateTimeImmutable $now): array
    {
        $ruleset = $this->rules->current();
        $thresholds = $this->blocklistSettings->thresholds();
        $sources = [];
        foreach ($this->store->attemptSummary($now->setTimestamp($thresholds->windowStart($now->getTimestamp()))) as $source) {
            // the first address of the network stands for it: a rule that covers one covers the network's failures
            $address = Address::fromString(explode('/', $source['subject'])[0]);
            $state = 'none';
            if (null !== $address) {
                $state = match (true) {
                    $ruleset->isAllowed($address, $now->getTimestamp()) => 'allowed',
                    null !== $ruleset->blocking($address, $now->getTimestamp()) => 'blocked',
                    default => 'none',
                };
            }
            $sources[] = $source + ['state' => $state, 'names' => implode(', ', $source['usernames'])];
        }

        return $sources;
    }

    /** A length in minutes as people say it: minutes, hours from one hour, days from two days. */
    private function duration(int $minutes): string
    {
        return match (true) {
            0 === $minutes => $this->translate('duration.forever'),
            $minutes >= 2880 && 0 === $minutes % 1440 => $this->translate('duration.days', [(string) intdiv($minutes, 1440)]),
            $minutes >= 60 && 0 === $minutes % 60 => $this->translate('duration.hours', [(string) intdiv($minutes, 60)]),
            default => $this->translate('duration.minutes', [(string) $minutes]),
        };
    }

    private function account(): ?string
    {
        $account = $this->securityContext->getAccount();

        return null !== $account ? $account->getAccountIdentifier() : null;
    }

    /** @param array<int, string> $arguments */
    private function flash(string $id, array $arguments = [], string $severity = Message::SEVERITY_OK): void
    {
        $this->addFlashMessage($this->translate($id, $arguments), '', $severity);
    }

    /** @param array<int, string> $arguments */
    private function translate(string $id, array $arguments = []): string
    {
        return (string) $this->translator->translateById($id, $arguments, null, null, 'Main', 'Calmfox.IpBlocklist');
    }
}
