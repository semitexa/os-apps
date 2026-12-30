<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Semitexa\Core\Tool\AppAccessSubject;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\OsApps\Application\Ui\Form\CreateGroupAction;
use Semitexa\OsApps\Tests\Support\BooksApp;
use Semitexa\OsApps\Tests\Support\DraftApp;
use Semitexa\OsApps\Tests\Support\Install;
use Semitexa\OsApps\Tests\Support\TilesApp;
use Semitexa\Platform\User\Domain\Enum\UserRole;
use Semitexa\Platform\User\Domain\Enum\UserStatus;
use Semitexa\Platform\User\Domain\Model\PlatformUser;
use Semitexa\PlatformUi\Domain\Model\Field\UiField;
use Semitexa\Ssr\Application\Service\I18n\Translator;

final class WhatTheWindowsShowTest extends TestCase
{
    private Install $install;
    private OsWords $words;

    protected function setUp(): void
    {
        $this->install = new Install();
        $this->words = new OsWords();
    }

    protected function tearDown(): void
    {
        $this->install->close();
    }

    #[Test]
    public function an_admin_sees_the_apps_of_their_site_and_the_owner_every_app_of_the_code(): void
    {
        $admin = $this->keeper(Install::ADMIN_A);
        self::assertSame(['Apps', 'files', 'notes', 'reading', 'settings'], array_column($this->install->view->apps($admin, 'site-a', $this->words), 'name'));
        self::assertNull($this->install->view->app($admin, 'site-a', 'terminal', $this->words));
        self::assertNull($this->install->view->app($admin, 'site-a', 'forbidden', $this->words));

        $owner = $this->keeper(Install::OWNER);
        self::assertSame(['Apps', 'books', 'draft', 'files', 'forbidden', 'notes', 'reading', 'settings', 'terminal'], array_column($this->install->view->apps($owner, 'site-a', $this->words), 'name'));
        self::assertSame(
            ['Apps' => null, 'books' => null, 'draft' => null, 'files' => null, 'forbidden' => 'os-apps.unmanaged.not-allowed', 'notes' => null, 'reading' => null, 'settings' => 'os-apps.unmanaged.essential', 'terminal' => 'os-apps.unmanaged.operator'],
            array_column($this->install->view->apps($owner, 'site-a', $this->words), 'why', 'name'),
        );
        self::assertNull($this->install->view->app($owner, 'site-a', 'no-app', $this->words));
    }

    #[Test]
    public function an_app_whose_name_is_digits_is_shown_like_any_other(): void
    {
        $this->install->close();
        $this->install = new Install(more: [TilesApp::class]);
        foreach ([Install::OWNER, Install::ADMIN_A] as $id) {
            $keeper = $this->keeper($id);
            self::assertContains('2048', array_column($this->install->view->apps($keeper, 'site-a', $this->words), 'name'), $id);
            self::assertSame('2048', $this->install->view->app($keeper, 'site-a', '2048', $this->words)['app']['name'] ?? null, $id);
            self::assertContains('2048', array_column($this->install->view->person($keeper, 'site-a', Install::EDITOR_A, $this->words)['apps'] ?? [], 'name'), $id);
        }
        self::assertTrue($this->install->change->grantToPerson('2048', 'admin@a.test')->done);
        self::assertSame(['admin@a.test'], array_column($this->install->view->app($this->keeper(Install::OWNER), 'site-a', '2048', $this->words)['holders'] ?? [], 'label'));
    }

    /** An app of a project's module is named to the site that has it, or that the owner gave it, and to nobody else. */
    #[Test]
    #[TestWith(['books'])]
    #[TestWith(['draft'])]
    public function an_app_of_another_site_is_not_there_for_an_admin(string $app): void
    {
        $this->install->as(Install::OWNER)->change->grantToPerson($app, 'editor@a.test'); // which alone opens nothing
        $group = $this->install->change->createGroup('desk', false)->id;
        $this->install->change->grantToGroup($app, $group);
        self::assertSame([false, 'os-apps.because.not-of-site'], $this->answer(Install::EDITOR_A, $app, as: Install::OWNER));

        $admin = $this->keeper(Install::ADMIN_A);
        self::assertNotContains($app, array_column($this->install->view->apps($admin, 'site-a', $this->words), 'name'));
        self::assertNull($this->install->view->app($admin, 'site-a', $app, $this->words));
        self::assertNull($this->answer(Install::EDITOR_A, $app), 'nor on a person\'s page');
        self::assertSame([[]], array_column($this->install->view->groups($admin, 'site-a'), 'apps'), 'nor at a group');
        foreach ([
            $this->install->change->grantToPerson($app, 'editor@a.test'), $this->install->change->grantToGroup($app, $group), $this->install->change->grantToGroupNamed($app, 'desk'),
            $this->install->change->takeBack($app, 'user', Install::EDITOR_A), $this->install->change->takeBackFrom($app, 'user', 'editor@a.test'),
            $this->install->change->takeBackFrom($app, 'user', 'admin@a.test'),
        ] as $answer) {
            self::assertSame([false, 'os-apps.said.no-such-app'], [$answer->done, $answer->said], 'the refusal is that of a name that is no app');
        }

        foreach (['on', 'restricted'] as $state) {
            $this->install->as(Install::OWNER)->change->setState($app, $state);
            self::assertNotNull($this->install->view->app($this->keeper(Install::ADMIN_A), 'site-a', $app, $this->words), "{$state}: the owner gave it to the site");
        }
        $this->install->as(Install::OWNER)->change->setState($app, 'off');
        self::assertNull($this->install->view->app($this->keeper(Install::ADMIN_A), 'site-a', $app, $this->words));
    }

    #[Test]
    public function an_install_with_one_site_has_every_app_and_no_group_of_every_site(): void
    {
        $this->install->close();
        $this->install = new Install(site: null, sites: false);
        $owner = $this->keeper(Install::OWNER);
        $group = $this->install->change->createGroup('desk', false)->id;

        self::assertSame(['Apps', 'books', 'draft', 'files', 'notes', 'reading', 'settings'], array_column($this->install->view->apps(AppAccessSubject::adminOf(Install::ADMIN_A, ''), '', $this->words), 'name'));
        self::assertSame([false], array_column($this->install->view->groups($owner, ''), 'shared'));
        self::assertFalse($this->install->view->group($owner, '', $group, $this->words)['shared'] ?? null);
        self::assertSame(['name'], $this->askedOfANewGroup());
    }

    #[Test]
    public function on_the_root_site_of_more_a_group_is_one_of_every_site(): void
    {
        $this->install->as(Install::OWNER);
        self::assertSame(['name', 'shared'], $this->askedOfANewGroup(), 'on any other the owner chooses');
        $this->install->as(Install::ADMIN_A);
        self::assertSame(['name'], $this->askedOfANewGroup());

        $this->install->close();
        $this->install = new Install(site: '');
        $owner = $this->keeper(Install::OWNER);
        $this->install->change->createGroup('desk', false);

        self::assertSame([true], array_column($this->install->view->groups($owner, ''), 'shared'));
        self::assertSame(['name'], $this->askedOfANewGroup(), 'there is nothing to choose');
        self::assertSame([true, false], [$this->install->apps->isOfSite(BooksApp::class, ''), $this->install->apps->isOfSite(DraftApp::class, '')], 'a module is given to the root site by the name `default`');
    }

    #[Test]
    public function what_other_sites_say_is_shown_to_the_owner_alone(): void
    {
        $owner = $this->keeper(Install::OWNER);
        $this->install->store->setState($owner, 'site-b', 'notes', \Semitexa\Core\Tool\AppSiteState::Off);

        self::assertSame(['site-b'], array_column($this->install->view->app($owner, 'site-a', 'notes', $this->words)['sites'] ?? [], 'site'));
        self::assertSame([], $this->install->view->app($this->keeper(Install::ADMIN_A), 'site-a', 'notes', $this->words)['sites'] ?? null);
    }

    #[Test]
    public function a_person_is_shown_what_opens_and_why(): void
    {
        $change = $this->install->as(Install::OWNER)->change;
        self::assertSame([true, 'os-apps.because.default'], $this->answer(Install::EDITOR_A, 'notes'));
        $change->setState('notes', 'on');
        self::assertSame([true, 'os-apps.because.on'], $this->answer(Install::EDITOR_A, 'notes'));
        $change->setState('notes', 'off');
        self::assertSame([false, 'os-apps.because.off'], $this->answer(Install::EDITOR_A, 'notes'));
        self::assertSame([false, 'os-apps.because.off'], $this->answer(Install::ADMIN_A, 'notes'));
        $change->setState('notes', 'restricted');
        self::assertSame([false, 'os-apps.because.not-granted'], $this->answer(Install::EDITOR_A, 'notes'));
        self::assertSame([true, 'os-apps.because.admin'], $this->answer(Install::ADMIN_A, 'notes'));

        $group = $change->createGroup('desk', false)->id;
        $change->grantToGroup('notes', $group);
        self::assertSame([false, 'os-apps.because.not-granted'], $this->answer(Install::EDITOR_A, 'notes'));
        $change->addMember($group, 'editor@a.test');
        self::assertSame([true, 'os-apps.because.group'], $this->answer(Install::EDITOR_A, 'notes'));
        $change->grantToPerson('notes', 'editor@a.test');
        self::assertSame([true, 'os-apps.because.granted'], $this->answer(Install::EDITOR_A, 'notes'));

        $change->addMember($group, 'member@a.test');
        self::assertSame([false, 'os-apps.because.staff-only'], $this->answer(Install::MEMBER_A, 'notes'), 'a grant lifts nobody');
        self::assertSame([true, 'os-apps.because.default'], $this->answer(Install::MEMBER_A, 'reading'));

        self::assertSame([false, 'os-apps.because.not-for-role'], $this->answer(Install::EDITOR_A, 'files'), 'its window is not an editor\'s');
        $this->install->people->save(($this->install->people->findById(Install::EDITOR_A) ?? self::fail('gone'))->withStatus(UserStatus::Disabled));
        self::assertSame([false, 'os-apps.because.no-sign-in'], $this->answer(Install::EDITOR_A, 'notes'), 'an account that is switched off opens nothing');
    }

    #[Test]
    public function an_account_of_another_site_and_the_owner_are_nobody_here(): void
    {
        foreach ([Install::EDITOR_B, Install::OWNER, '019f0000-0000-7000-8000-00000000dead', ''] as $id) {
            self::assertNull($this->install->view->person($this->keeper(Install::ADMIN_A), 'site-a', $id, $this->words));
        }
    }

    /** The store of accounts throws on what is no id, and an address may hold anything. */
    #[Test]
    #[TestWith(['no-such-id'])]
    #[TestWith(['zzzzzzzz-zzzz-zzzz-zzzz-zzzzzzzzzzzz'])]
    #[TestWith(["019f0000-0000-7000-8000-0000000000a2\n"])]
    public function what_is_no_id_is_not_asked_of_the_store(string $id): void
    {
        $this->install->people->throwOn = $id;

        self::assertNull($this->install->view->person($this->keeper(Install::ADMIN_A), 'site-a', $id, $this->words));
    }

    /** A grant and a change stay readable when who they name is gone, is a group the reader does not keep, or was no account at all. */
    #[Test]
    public function who_holds_an_app_is_named_whatever_became_of_them(): void
    {
        $change = $this->install->as(Install::OWNER)->change;
        $shared = $this->install->roles->create('', 'auditors', []);
        $change->grantToGroup('notes', $shared);
        $change->grantToPerson('notes', 'editor@a.test');
        $this->install->store->setState(AppAccessSubject::owner('cli:deploy'), 'site-a', 'notes', \Semitexa\Core\Tool\AppSiteState::Restricted);
        $this->install->people->delete(Install::EDITOR_A);

        $one = $this->install->view->app($this->keeper(Install::ADMIN_A), 'site-a', 'notes', $this->words);
        self::assertEqualsCanonicalizing([['os-apps.owners-group', false], ['os-apps.gone-account', false]], array_map(static fn (array $row): array => [$row['label'], $row['known']], $one['holders'] ?? []));
        self::assertStringEndsWith('os-apps.did.state · os-apps.the-console', $one['history'][0] ?? '');
        self::assertStringEndsWith('os-apps.did.grant · os-apps.the-owner', $one['history'][1] ?? '');
        self::assertStringNotContainsString('auditors', json_encode($one, JSON_THROW_ON_ERROR), 'it is the owner\'s, and an admin is not told its name');
        self::assertStringNotContainsString('install.test', json_encode($one, JSON_THROW_ON_ERROR));

        $asOwner = $this->install->view->app($this->keeper(Install::OWNER), 'site-a', 'notes', $this->words);
        self::assertContains('auditors', array_column($asOwner['holders'] ?? [], 'label'));
        self::assertStringEndsWith('os-apps.did.grant · owner@install.test', $asOwner['history'][1] ?? '');
    }

    #[Test]
    public function an_account_that_moved_to_another_site_and_a_group_of_the_owner_are_not_named_to_an_admin(): void
    {
        $change = $this->install->as(Install::OWNER)->change;
        $change->grantToPerson('notes', 'editor@a.test');
        $cashiers = $this->install->roles->create('site-a', 'cashiers', ['orders.manage']);
        $this->install->roles->assign(Install::ADMIN_A, $cashiers);
        $this->install->roles->assign(Install::MEMBER_A, $cashiers);
        $change->grantToGroup('reading', $cashiers);
        $change->setState('reading', 'restricted');
        $editor = $this->install->people->findById(Install::EDITOR_A) ?? self::fail('gone');
        $this->install->people->save(new PlatformUser(id: $editor->getId(), email: 'editor@b.example', passwordHash: 'x', tenantId: 'site-b', role: UserRole::Editor));

        $holder = $this->install->view->app($this->keeper(Install::ADMIN_A), 'site-a', 'notes', $this->words)['holders'][0] ?? null;
        self::assertSame(['os-apps.other-account', false], [$holder['label'] ?? null, $holder['known'] ?? null]);
        Translator::setPackageLocaleDirs(['os-apps' => dirname(__DIR__, 2) . '/src/Application/View/locales']); // the group stands in the middle of a text
        Translator::reset();
        self::assertSame([true, 'Given to a group this person is in: a group the owner keeps'], $this->answer(Install::MEMBER_A, 'reading'));
        self::assertSame([true, 'Given to a group this person is in: cashiers'], $this->answer(Install::MEMBER_A, 'reading', as: Install::OWNER));
    }

    /** @return array{bool, string}|null */
    private function answer(string $account, string $app, string $as = Install::ADMIN_A): ?array
    {
        $keeper = $this->install->people->findById($as)?->isOwner() === true ? AppAccessSubject::owner($as) : AppAccessSubject::adminOf($as, 'site-a');
        foreach ($this->install->view->person($keeper, 'site-a', $account, $this->words)['apps'] ?? [] as $row) {
            if ($row['name'] === $app) {
                return [$row['opens'], $row['why']];
            }
        }

        return null;
    }

    /** @return list<string> */
    private function askedOfANewGroup(): array
    {
        return array_map(static fn (UiField $field): string => $field->name, Install::with(new CreateGroupAction(), ['visit' => $this->install->visit])->fields());
    }

    private function keeper(string $id): AppAccessSubject
    {
        return $this->install->as($id)->visit->keeper() ?? self::fail('keeps no access');
    }
}
