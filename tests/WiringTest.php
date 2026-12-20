<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Tests;

use Calmfox\IpBlocklist\Core\Ban\Thresholds;
use Calmfox\IpBlocklist\Core\Http\Scope;
use Calmfox\IpBlocklist\Core\Rules\Rule;
use PHPUnit\Framework\TestCase;

/**
 * The parts of the package that only meet at runtime inside Neos: translation ids used in the
 * template and classes, the privileges every controller action needs, the module, the
 * middleware and the cache in the configuration, the tables in the migrations. A mistake in
 * any of them is a page that says "flash.blocked" or an administrator who is refused the very
 * page the menu sent them to, and neither shows up until somebody clicks. Read from the files,
 * so these tests need no Neos either.
 */
final class WiringTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    /** The stylesheets Neos really ships for modules (Resources/Public/Styles), in 8.3 and 9. */
    private const MODULE_STYLESHEETS = ['Main', 'Lite', 'Minimal'];

    /** Texts that are the same in both languages on purpose: an abbreviation both use. */
    private const SAME_IN_BOTH = ['duration.minutes'];

    private const VIEWS = ['blocked', 'allowed', 'attempts', 'history'];
    private const PROBLEMS = ['invalid', 'tooWide', 'own', 'duplicate'];

    public function testEveryTranslationIdInUseExistsInEnglishAndPolish(): void
    {
        $english = $this->units('en');
        $polish = $this->units('pl');

        foreach ($this->usedIds() as $id) {
            self::assertArrayHasKey($id, $english, sprintf('"%s" is used but missing from en/Main.xlf', $id));
            self::assertArrayHasKey($id, $polish, sprintf('"%s" is used but missing from pl/Main.xlf', $id));
        }
    }

    public function testNothingIsTranslatedThatIsNotUsed(): void
    {
        $used = $this->usedIds();

        foreach (array_keys($this->units('en')) as $id) {
            self::assertContains($id, $used, sprintf('"%s" is in en/Main.xlf but nothing uses it', $id));
        }
    }

    public function testBothLanguagesHaveTheSameUnits(): void
    {
        foreach (['Main', 'Modules'] as $source) {
            self::assertSame(array_keys($this->units('en', $source)), array_keys($this->units('pl', $source)), $source);
        }
    }

    public function testPolishIsReallyTranslatedAndKeepsItsPlaceholders(): void
    {
        foreach (['Main', 'Modules'] as $source) {
            $english = $this->units('en', $source);
            foreach ($this->units('pl', $source) as $id => $unit) {
                self::assertNotSame('', trim($unit['target']), sprintf('"%s" has no Polish text', $id));
                self::assertSame($english[$id]['source'], $unit['source'], sprintf('"%s" has a different English source in the two files', $id));
                if (!\in_array($id, self::SAME_IN_BOTH, true)) {
                    self::assertNotSame($unit['source'], $unit['target'], sprintf('"%s" repeats the English text instead of translating it', $id));
                }
                self::assertSame(self::placeholders($unit['source']), self::placeholders($unit['target']), sprintf('"%s" lost or gained a placeholder', $id));
            }
        }
    }

    /** House style: a sentence with a dash in it is two sentences. */
    public function testNoEmDashInWhatPeopleRead(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/Resources/Private/Translations'));
        foreach ($files as $file) {
            if ($file->isFile()) {
                self::assertStringNotContainsString('—', (string) file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }

    /**
     * Neos denies every controller action that no privilege grants. An action without one is
     * an HTTP 403 on a page nobody can reach any other way.
     */
    public function testEveryControllerActionIsCoveredByAPrivilege(): void
    {
        $matchers = $this->privilegeMatchers();
        self::assertNotEmpty($this->controllerActions());

        foreach ($this->controllerActions() as [$class, $action]) {
            $covered = false;
            foreach ($matchers as [$classPattern, $methodPattern]) {
                $classRegex = '/^' . str_replace('\\', '\\\\', $classPattern) . '$/';
                if (1 === preg_match($classRegex, $class) && 1 === preg_match('/^' . $methodPattern . '$/', $action)) {
                    $covered = true;
                }
            }
            self::assertTrue($covered, sprintf('%s->%s() has no privilege in Policy.yaml', $class, $action));
        }
    }

    /** The list decides who gets in. Only administrators see it and only administrators change it. */
    public function testOnlyAdministratorsAreGrantedAnything(): void
    {
        $policy = (string) file_get_contents(self::ROOT . '/Configuration/Policy.yaml');

        preg_match('/^roles:(.*)$/ms', $policy, $roles);
        preg_match_all("/^  '([^']+)':$/m", $roles[1], $names);
        self::assertSame(['Neos.Neos:Administrator'], $names[1]);
        foreach (['View', 'Manage'] as $target) {
            self::assertStringContainsString("privilegeTarget: 'Calmfox.IpBlocklist:" . $target . "'", $roles[1]);
        }
    }

    public function testTheModulePointsAtAControllerPrivilegeAndStylesheetThatExist(): void
    {
        $settings = (string) file_get_contents(self::ROOT . '/Configuration/Settings.yaml');
        $policy = (string) file_get_contents(self::ROOT . '/Configuration/Policy.yaml');

        preg_match_all("/controller: '(Calmfox\\\\IpBlocklist\\\\Controller\\\\Module\\\\\\w+)'/", $settings, $controllers);
        self::assertCount(1, $controllers[1]);
        foreach ($controllers[1] as $controller) {
            self::assertFileExists(self::classFile($controller));
        }

        preg_match_all("/privilegeTarget: '([^']+)'/", $settings, $targets);
        self::assertNotEmpty($targets[1]);
        foreach ($targets[1] as $target) {
            self::assertStringContainsString("'$target':", $policy, sprintf('the module privilege %s is not declared in Policy.yaml', $target));
        }

        preg_match_all("/mainStylesheet: '([^']+)'/", $settings, $stylesheets);
        foreach ($stylesheets[1] as $stylesheet) {
            self::assertContains($stylesheet, self::MODULE_STYLESHEETS, 'the name must match the file in Neos.Neos, including its case');
        }
        self::assertFileExists(self::ROOT . '/Resources/Private/Templates/Module/Blocklist/Index.html');
    }

    /**
     * The module labels live in their own source, which Neos sends to the content editor's
     * menu (xliff.json). Every label the settings name must exist there in both languages, and
     * the source must be listed for sending, or the menu shows raw ids.
     */
    public function testTheModuleLabelsAreTranslatedAndSentToTheContentEditor(): void
    {
        $settings = (string) file_get_contents(self::ROOT . '/Configuration/Settings.yaml');
        preg_match_all("/'Calmfox\\.IpBlocklist:(\\w+):([\\w.]+)'/", $settings, $labels, \PREG_SET_ORDER);
        self::assertCount(2, $labels);

        foreach ($labels as [, $source, $id]) {
            self::assertSame('Modules', $source, 'module labels belong in Modules.xlf, the source the content editor receives');
            foreach (['en', 'pl'] as $language) {
                self::assertArrayHasKey($id, $this->units($language, 'Modules'), sprintf('"%s" is missing from %s/Modules.xlf', $id, $language));
            }
        }
        self::assertMatchesRegularExpression("/autoInclude:\\s+'Calmfox\\.IpBlocklist':\\s+- Modules/", $settings);
    }

    /** The middleware has to run before the session, and after Flow knows the visitor's real address. */
    public function testTheMiddlewareIsRegisteredRightAfterTheTrustedProxies(): void
    {
        $settings = (string) file_get_contents(self::ROOT . '/Configuration/Settings.yaml');

        self::assertMatchesRegularExpression("/position: 'after trustedProxies'\\s+middleware: '([^']+)'/", $settings);
        preg_match("/position: 'after trustedProxies'\\s+middleware: '([^']+)'/", $settings, $middleware);
        self::assertFileExists(self::classFile($middleware[1]));
    }

    /** The cache the rules are kept in is declared, and handed to the class that reads it. */
    public function testTheCacheIsDeclaredAndInjected(): void
    {
        $caches = (string) file_get_contents(self::ROOT . '/Configuration/Caches.yaml');
        $objects = (string) file_get_contents(self::ROOT . '/Configuration/Objects.yaml');

        preg_match('/^(\w+):$/m', $caches, $cache);
        self::assertStringContainsString('value: ' . $cache[1], $objects);
        preg_match('/^([\w\\\\]+):$/m', $objects, $class);
        self::assertFileExists(self::classFile($class[1]));
        self::assertStringContainsString('protected $cache;', (string) file_get_contents(self::classFile($class[1])));
    }

    /** The core is kept out of Flow's proxies; everything else of ours is left in. */
    public function testFlowLeavesTheCoreAlone(): void
    {
        $settings = (string) file_get_contents(self::ROOT . '/Configuration/Settings.yaml');
        preg_match("/includeClasses:\\s+'Calmfox\\.IpBlocklist':\\s+- '([^']+)'/", $settings, $pattern);
        // YAML single quotes keep the backslashes as they are; the result is the regular expression Flow uses
        $regex = '/' . $pattern[1] . '/';

        self::assertSame(0, preg_match($regex, 'Calmfox\IpBlocklist\Core\Net\Address'));
        self::assertSame(1, preg_match($regex, 'Calmfox\IpBlocklist\Service\Store'));
        self::assertSame(1, preg_match($regex, 'Calmfox\IpBlocklist\Aop\SignInAspect'));
    }

    /** Each table an entity declares is created by both migrations, with every column the store writes. */
    public function testTheMigrationsCreateWhatTheStoreWrites(): void
    {
        $store = (string) file_get_contents(self::ROOT . '/Classes/Service/Store.php');
        preg_match_all("/const (?:ENTRIES|ATTEMPTS) = '(\\w+)'/", $store, $tables);
        self::assertCount(2, $tables[1]);
        // the columns named in the two inserts
        preg_match_all('/->insert\(self::\w+, \[(.*?)\]\);/s', $store, $inserts);
        self::assertCount(2, $inserts[1]);
        preg_match_all("/'(\\w+)' => /", implode('', $inserts[1]), $columns);
        self::assertGreaterThan(10, \count($columns[1]));

        foreach (['Mysql', 'Postgresql'] as $platform) {
            $files = glob(self::ROOT . "/Migrations/$platform/*.php") ?: [];
            self::assertCount(1, $files);
            $migration = (string) file_get_contents($files[0]);
            foreach ($tables[1] as $table) {
                self::assertStringContainsString('CREATE TABLE ' . $table . ' ', $migration, $platform);
                self::assertStringContainsString('DROP TABLE ' . $table, $migration, $platform);
            }
            foreach (array_unique($columns[1]) as $column) {
                self::assertMatchesRegularExpression('/[(, ]' . $column . ' (VARCHAR|DATETIME|TIMESTAMP)/', $migration, "$platform: $column");
            }
        }

        foreach (['Entry', 'Attempt'] as $entity) {
            $source = (string) file_get_contents(self::ROOT . "/Classes/Domain/Model/$entity.php");
            preg_match('/@ORM\\\\Table\(\s+\*\s+name="(\w+)"/', $source, $name);
            self::assertContains($name[1], $tables[1]);
        }
    }

    /** Every reason the form can be refused for has a sentence, and every tab its label and its "nothing here". */
    public function testEveryProblemViewKindAndScopeHasItsTexts(): void
    {
        $units = $this->units('en');
        $blocklist = (string) file_get_contents(self::ROOT . '/Classes/Service/Blocklist.php');
        preg_match_all("/const PROBLEM_\\w+ = '(\\w+)'/", $blocklist, $problems);
        self::assertSame(self::PROBLEMS, $problems[1]);

        foreach (self::PROBLEMS as $problem) {
            self::assertArrayHasKey('problem.' . $problem, $units);
            self::assertStringContainsString('{0}', $units['problem.' . $problem]['source'], 'the message names what was typed');
        }
        foreach (self::VIEWS as $view) {
            self::assertArrayHasKey('view.' . $view, $units);
            self::assertArrayHasKey('empty.' . $view, $units);
        }
        foreach (Rule::KINDS as $kind) {
            self::assertArrayHasKey('kind.' . $kind, $units);
        }
        foreach (Scope::ALL as $scope) {
            self::assertArrayHasKey('scope.' . $scope, $units);
            self::assertArrayHasKey('scope.short.' . $scope, $units);
        }
    }

    /** The defaults in Settings.yaml are the ones the core ships, so the two never drift apart. */
    public function testTheSettingsDefaultsMatchTheCore(): void
    {
        $settings = (string) file_get_contents(self::ROOT . '/Configuration/Settings.yaml');

        self::assertMatchesRegularExpression('/^      maximumAttempts: ' . Thresholds::DEFAULT_ATTEMPTS . '$/m', $settings);
        self::assertMatchesRegularExpression('/^      windowMinutes: ' . Thresholds::DEFAULT_WINDOW_MINUTES . '$/m', $settings);
        self::assertMatchesRegularExpression('/^      memoryDays: ' . Thresholds::DEFAULT_MEMORY_DAYS . '$/m', $settings);
        self::assertStringContainsString('banMinutes: [' . implode(', ', Thresholds::DEFAULT_BAN_MINUTES) . ']', $settings);
        self::assertMatchesRegularExpression('/^      scope: ' . Scope::LOGIN . '$/m', $settings);
        // an automatic block that hides the whole site, and blocking a proxy's address, are choices, not defaults
        self::assertMatchesRegularExpression('/^      skipInternal: true$/m', $settings);
    }

    /**
     * Fluid takes CSS braces for its own syntax, so a style block in a template breaks it in
     * ways that only show when the template renders. Styles stay in the stylesheet.
     */
    public function testNoTemplateCarriesAStyleBlock(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/Resources/Private'));
        foreach ($files as $file) {
            if ($file->isFile() && 'html' === $file->getExtension()) {
                self::assertStringNotContainsString('<style', (string) file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }

    /** @return array<string, array{source: string, target: string}> */
    private function units(string $language, string $source = 'Main'): array
    {
        $xml = simplexml_load_file(self::ROOT . "/Resources/Private/Translations/$language/$source.xlf");
        self::assertNotFalse($xml, "$language/$source.xlf is not well-formed");
        $xml->registerXPathNamespace('x', 'urn:oasis:names:tc:xliff:document:1.2');

        $units = [];
        foreach ($xml->xpath('//x:trans-unit') ?: [] as $unit) {
            $units[(string) $unit['id']] = ['source' => (string) $unit->source, 'target' => (string) $unit->target];
        }

        return $units;
    }

    /** @return list<string> */
    private function usedIds(): array
    {
        $ids = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/Resources/Private'));
        foreach ($files as $file) {
            if ($file->isFile() && 'html' === $file->getExtension()) {
                preg_match_all("/translate[ (]id[=:] ?[\"']([\\w.]+)[\"']/", (string) file_get_contents($file->getPathname()), $matches);
                $ids = [...$ids, ...$matches[1]];
            }
        }

        $classes = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/Classes'));
        foreach ($classes as $file) {
            if ($file->isFile() && 'php' === $file->getExtension()) {
                $source = (string) file_get_contents($file->getPathname());
                // every string that looks like a translation id, package keys excepted
                preg_match_all("/'(?!calmfox\\.|neos\\.)([a-z][a-zA-Z]*(?:\\.[a-zA-Z]+)+)'/", $source, $matches);
                $ids = [...$ids, ...$matches[1]];
            }
        }

        // ids built at runtime from a known set
        foreach (self::VIEWS as $view) {
            $ids[] = 'view.' . $view;
            $ids[] = 'empty.' . $view;
        }
        foreach (self::PROBLEMS as $problem) {
            $ids[] = 'problem.' . $problem;
        }
        foreach (Scope::ALL as $scope) {
            $ids[] = 'scope.' . $scope;
            $ids[] = 'scope.short.' . $scope;
        }

        return array_values(array_unique($ids));
    }

    /** @return list<array{0: string, 1: string}> class and method patterns, as Flow reads them */
    private function privilegeMatchers(): array
    {
        preg_match_all("/matcher: 'method\\((.+)->(.+)\\(\\)\\)'/", (string) file_get_contents(self::ROOT . '/Configuration/Policy.yaml'), $matches, \PREG_SET_ORDER);

        return array_map(static fn (array $match): array => [$match[1], $match[2]], $matches);
    }

    /** @return list<array{0: string, 1: string}> */
    private function controllerActions(): array
    {
        $actions = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/Classes/Controller'));
        foreach ($files as $file) {
            if (!$file->isFile() || 'php' !== $file->getExtension()) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            preg_match('/^namespace ([^;]+);/m', $source, $namespace);
            preg_match('/^class (\w+)/m', $source, $class);
            preg_match_all('/public function (\w+Action)\(/', $source, $methods);
            foreach ($methods[1] as $method) {
                $actions[] = [$namespace[1] . '\\' . $class[1], $method];
            }
        }

        return $actions;
    }

    private static function classFile(string $class): string
    {
        return self::ROOT . '/Classes/' . str_replace(['Calmfox\\IpBlocklist\\', '\\'], ['', '/'], $class) . '.php';
    }

    /** @return list<string> */
    private static function placeholders(string $text): array
    {
        preg_match_all('/\{\d+\}/', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    }
}
