<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Semitexa\Auth\Context\AuthContextStore;
use Semitexa\Core\Auth\AuthenticatableInterface;
use Semitexa\Core\Tool\AppAccessSubject;
use Semitexa\Core\Tool\AppAccessSubjectSourceInterface;
use Semitexa\Core\Tool\AsTool;
use Semitexa\Core\Tool\PartOfApp;
use Semitexa\Core\Tool\ToolCall;
use Semitexa\Core\Tool\ToolConfirmation;
use Semitexa\Core\Tool\ToolInterface;
use Semitexa\Core\Tool\ToolResult;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\Os\Domain\Contract\OsSurfaceSkillInterface;
use Semitexa\Os\Pipeline\OsAdminGate;
use Semitexa\OsApps\Application\Service\AppsApp;
use Semitexa\OsApps\Application\Service\Tool\AppAccessListTool;
use Semitexa\OsApps\Application\Service\Tool\AppGrantTool;
use Semitexa\OsApps\Application\Service\Tool\AppRevokeTool;
use Semitexa\OsApps\Application\Service\Tool\AppsListTool;
use Semitexa\OsApps\Application\Service\Tool\AppSiteStateTool;
use Semitexa\OsApps\Application\Service\Tool\ToolText;
use Semitexa\OsApps\Tests\Support\Install;
use Semitexa\OsApps\Tests\Support\JotterApp;
use Semitexa\OsApps\Tests\Support\TilesApp;
use Semitexa\Platform\User\Domain\Enum\UserRole;

/** The tools do what the windows do and are refused where they are; a person says names and addresses, not ids. */
final class ToolsTest extends TestCase
{
    private const array TOOLS = [AppsListTool::class, AppAccessListTool::class, AppGrantTool::class, AppRevokeTool::class, AppSiteStateTool::class];

    private Install $install;

    protected function setUp(): void
    {
        $this->install = new Install();
    }

    protected function tearDown(): void
    {
        $this->install->close();
    }

    /** Turning Apps off on a site closes them too, and what changes something is asked about first. */
    #[Test]
    public function every_tool_is_part_of_the_app_and_a_change_is_confirmed(): void
    {
        foreach (self::TOOLS as $class) {
            $reflection = new \ReflectionClass($class);
            self::assertSame(AppsApp::class, ($reflection->getAttributes(PartOfApp::class)[0] ?? self::fail("{$class} is part of no app"))->newInstance()->app);
            $tool = ($reflection->getAttributes(AsTool::class)[0] ?? self::fail("{$class} is no tool"))->newInstance();
            self::assertSame(in_array($class, [AppsListTool::class, AppAccessListTool::class], true), $tool->readOnly, $class);
            self::assertSame($tool->readOnly, $tool->confirmation === ToolConfirmation::Never, $class);
            self::assertSame($class === AppSiteStateTool::class, $tool->operatorOnly, $class);
            self::assertInstanceOf(OsSurfaceSkillInterface::class, $reflection->newInstance());
            self::assertSame(
                [UserRole::Owner, UserRole::Admin],
                array_values(array_filter(UserRole::cases(), static fn (UserRole $role): bool => OsAdminGate::roleOpens($role, $class::surface()))),
                "{$class}: the assistant offers it to whom the window opens",
            );
        }
    }

    #[Test]
    public function a_name_goes_before_the_title_of_another_app(): void
    {
        $this->install->close();
        $this->install = new Install(more: [JotterApp::class, TilesApp::class]);

        self::assertSame(['notes', 'jotter', '2048', '2048', 'nothing'], array_map(ToolText::app(...), ['NOTES', 'Jotter', '2048', 'tiles', 'nothing']));
    }

    #[Test]
    public function an_admin_gives_an_app_by_its_title_and_sees_who_has_it(): void
    {
        $this->install->roles->create('site-a', 'desk', []);
        $this->install->as(Install::ADMIN_A);

        self::assertFalse($this->ask(AppGrantTool::class, ['app' => 'NOTES', 'email' => 'editor@a.test'])->isError);
        self::assertFalse($this->ask(AppGrantTool::class, ['app' => 'Notes', 'group' => 'desk'])->isError);
        self::assertStringContainsString('editor@a.test', $this->ask(AppAccessListTool::class, ['app' => 'notes'])->text);
        self::assertSame(['people' => 1, 'groups' => 1], $this->listed('notes'));

        self::assertFalse($this->ask(AppRevokeTool::class, ['app' => 'notes', 'group' => 'desk'])->isError);
        self::assertFalse($this->ask(AppRevokeTool::class, ['app' => 'notes', 'email' => 'editor@a.test'])->isError);
        self::assertSame(['people' => 0, 'groups' => 0], $this->listed('notes'));
    }

    #[Test]
    public function the_owner_sets_what_the_site_says_and_takes_it_back(): void
    {
        $this->install->as(Install::OWNER);
        foreach (['Restricted' => 'restricted', 'off' => 'off', 'unset' => null] as $said => $kept) {
            self::assertFalse($this->ask(AppSiteStateTool::class, ['app' => 'notes', 'state' => $said])->isError);
            self::assertSame($kept, ($this->install->store->states('site-a')['notes'] ?? null)?->value);
        }
        self::assertTrue($this->ask(AppSiteStateTool::class, ['app' => 'notes', 'state' => 'closed'])->isError);

        self::assertTrue($this->ask(AppSiteStateTool::class, ['app' => 'notes', 'state' => 'off'], as: Install::ADMIN_A)->isError);
        self::assertSame([], $this->install->store->states('site-a'));
    }

    /** @param class-string<ToolInterface> $tool */
    #[Test]
    #[TestWith([AppGrantTool::class])]
    #[TestWith([AppRevokeTool::class])]
    public function a_person_or_a_group_never_both_and_never_neither(string $tool): void
    {
        $this->install->as(Install::ADMIN_A);
        self::assertTrue($this->ask($tool, ['app' => 'notes'])->isError);
        self::assertTrue($this->ask($tool, ['app' => 'notes', 'email' => 'editor@a.test', 'group' => 'desk'])->isError);
        self::assertSame([], $this->install->store->events('site-a'));
    }

    #[Test]
    public function an_editor_is_told_nothing(): void
    {
        $this->install->as(Install::EDITOR_A);
        foreach ([[AppsListTool::class, []], [AppAccessListTool::class, ['app' => 'notes']], [AppAccessListTool::class, ['email' => 'editor@a.test']]] as [$tool, $arguments]) {
            $answer = $this->ask($tool, $arguments);
            self::assertSame([true, 'os-apps.said.not-yours'], [$answer->isError, $answer->text]);
        }
    }

    #[Test]
    public function an_admin_whose_apps_window_is_off_is_told_nothing_by_the_tools_either(): void
    {
        $this->install->as(Install::OWNER)->change->setState('Apps', 'off');
        $this->install->as(Install::ADMIN_A);

        foreach ([[AppsListTool::class, []], [AppAccessListTool::class, ['app' => 'notes']], [AppGrantTool::class, ['app' => 'notes', 'email' => 'editor@a.test']]] as [$tool, $arguments]) {
            self::assertTrue($this->ask($tool, $arguments)->isError, $tool);
        }
    }

    /** Over /mcp it is a key and no person: the owner's opens everything, a site's speaks for that site. */
    #[Test]
    public function a_key_of_the_installation_or_of_the_site_uses_them_and_a_key_of_another_does_not(): void
    {
        $grant = [AppGrantTool::class, ['app' => 'notes', 'email' => 'editor@a.test']];
        $state = [AppSiteStateTool::class, ['app' => 'notes', 'state' => 'restricted']];

        AuthContextStore::setUser(new Key(AppAccessSubject::siteCredential('site-b')));
        self::assertTrue($this->ask(...$grant)->isError);
        self::assertTrue($this->ask(AppsListTool::class, [])->isError);

        AuthContextStore::setUser(new Key(AppAccessSubject::siteCredential('site-a')));
        self::assertFalse($this->ask(...$grant)->isError);
        self::assertTrue($this->ask(...$state)->isError);
        self::assertStringContainsString('editor@a.test', $this->ask(AppAccessListTool::class, ['app' => 'notes'])->text);

        AuthContextStore::setUser(new Key(AppAccessSubject::owner('key-1')));
        self::assertFalse($this->ask(...$state)->isError);
        $history = $this->install->view->app(AppAccessSubject::owner(Install::OWNER), 'site-a', 'notes', new OsWords())['history'] ?? [];
        self::assertStringEndsWith('os-apps.did.state · os-apps.gone-account', $history[0] ?? '');
        self::assertStringEndsWith('os-apps.did.grant · os-apps.site-token', $history[1] ?? '');
    }

    #[Test]
    public function what_one_person_opens_is_said_with_the_reason(): void
    {
        $this->install->as(Install::OWNER)->change->setState('notes', 'restricted');

        $said = $this->ask(AppAccessListTool::class, ['email' => 'editor@a.test'], as: Install::ADMIN_A)->text;
        self::assertStringContainsString('Notes: os-apps.opens-not. os-apps.because.not-granted', $said);
        self::assertStringContainsString('Reading: os-apps.opens. os-apps.because.default', $said);
        self::assertTrue($this->ask(AppAccessListTool::class, ['email' => 'editor@b.test'])->isError, 'an account of another site');
    }

    /** @return array{people: mixed, groups: mixed} */
    private function listed(string $app): array
    {
        $apps = $this->ask(AppsListTool::class, [])->structured['apps'] ?? [];
        self::assertIsArray($apps);
        foreach ($apps as $row) {
            if (is_array($row) && $row['name'] === $app) {
                return ['people' => $row['people'], 'groups' => $row['groups']];
            }
        }
        self::fail("{$app} is not listed");
    }

    /**
     * @param class-string<ToolInterface> $tool
     * @param array<string, mixed> $arguments
     */
    private function ask(string $tool, array $arguments, ?string $as = null): ToolResult
    {
        if ($as !== null) {
            $this->install->as($as);
        }
        $asked = new $tool();
        foreach (['change' => $this->install->change, 'visit' => $this->install->visit, 'view' => $this->install->view, 'users' => $this->install->people] as $name => $part) {
            if (property_exists($asked, $name)) {
                Install::with($asked, [$name => $part]);
            }
        }

        return $asked->call($arguments, new ToolCall(surface: 'web'));
    }
}

/** A principal that says itself who it is to the app rule, as a credential of semitexa/api does. */
final readonly class Key implements AuthenticatableInterface, AppAccessSubjectSourceInterface
{
    public function __construct(private AppAccessSubject $subject) {}
    public function getId(): string { return 'key-1'; }
    public function getAuthIdentifierName(): string { return 'machine_credential_id'; }
    public function getAuthIdentifier(): string { return 'key-1'; }
    public function appAccessSubject(?string $tenantId): AppAccessSubject { return $this->subject; }
}
