<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Semitexa\OsApps\Tests\Support\Install;
use Semitexa\Platform\User\Application\Service\AppAccessStore;

/** What is refused says why, and what is done says whether it counts already. The texts are their keys: no language pack is loaded here. */
final class WhatIsSaidOfAChangeTest extends TestCase
{
    private Install $install;

    protected function setUp(): void
    {
        $this->install = new Install();
        $this->install->as(Install::ADMIN_A);
    }

    protected function tearDown(): void
    {
        $this->install->close();
    }

    #[Test]
    #[TestWith(['notes', 'nobody@a.test', 'os-apps.said.no-such-person'])]
    #[TestWith(['notes', 'editor@b.test', 'os-apps.said.no-such-person'])] // of another site, and that is not said
    #[TestWith(['notes', 'owner@install.test', 'os-apps.said.no-such-person'])]
    #[TestWith(['notes', '', 'os-apps.said.no-such-person'])]
    #[TestWith(['notes', 'member@a.test', 'os-apps.said.staff-only'])]
    #[TestWith(['files', 'editor@a.test', 'os-apps.said.not-for-role'])] // the console opens it to admins alone
    #[TestWith(['settings', 'editor@a.test', 'os-apps.said.no-such-app'])]
    #[TestWith(['terminal', 'editor@a.test', 'os-apps.said.no-such-app'])]
    #[TestWith(['forbidden', 'editor@a.test', 'os-apps.said.no-such-app'])]
    #[TestWith(['no-app', 'editor@a.test', 'os-apps.said.no-such-app'])]
    public function an_app_is_not_given_where_it_could_not_count(string $app, string $email, string $said): void
    {
        $answer = $this->install->change->grantToPerson($app, $email);

        self::assertSame([false, $said], [$answer->done, $answer->said]);
        self::assertSame([], $this->install->store->grants('site-a'));
    }

    #[Test]
    public function a_grant_to_an_app_that_is_not_restricted_says_that_it_waits(): void
    {
        self::assertSame('os-apps.said.given os-apps.said.counts-when-restricted', $this->install->change->grantToPerson('notes', 'editor@a.test')->said);
        $this->install->as(Install::OWNER)->change->setState('notes', 'restricted');
        self::assertSame('os-apps.said.held-already', $this->install->as(Install::ADMIN_A)->change->grantToPerson('notes', 'editor@a.test')->said);
        self::assertSame('os-apps.said.given', $this->install->change->grantToPerson('notes', 'admin@a.test')->said);
    }

    #[Test]
    public function an_admin_is_told_nothing_of_a_group_that_is_not_theirs(): void
    {
        $permits = $this->install->roles->create('site-a', 'cashiers', ['orders.manage']);
        $shared = $this->install->roles->create('', 'auditors', []);
        foreach ([$permits, $shared, 'no-such-id'] as $id) {
            self::assertSame('os-apps.said.no-such-group', $this->install->change->grantToGroup('notes', $id)->said);
            self::assertNull($this->install->view->group($this->install->visit->keeper() ?? self::fail('the admin keeps access'), 'site-a', $id, new \Semitexa\Os\Application\Service\OsWords()));
        }
        foreach (['cashiers', 'auditors', 'nothing'] as $name) {
            self::assertSame('os-apps.said.no-such-group', $this->install->change->grantToGroupNamed('notes', $name)->said);
        }
        self::assertSame([], $this->install->store->grants('site-a'));
    }

    /** The owner made one for the site and then one for every site: by name nobody can say which is meant. */
    #[Test]
    public function two_groups_of_one_name_are_told_apart_in_the_window_alone(): void
    {
        $change = $this->install->as(Install::OWNER)->change;
        [$ofSite, $shared] = [(string) $change->createGroup('desk', false)->id, (string) $change->createGroup('desk', true)->id];

        self::assertSame([false, 'os-apps.said.more-than-one'], [($said = $change->grantToGroupNamed('notes', 'desk'))->done, $said->said]);
        self::assertSame([], $this->install->store->grants('site-a'));
        $change->grantToGroup('notes', $shared);
        self::assertSame('os-apps.said.taken-back', $change->takeBackFrom('notes', AppAccessStore::ROLE, 'desk')->said, 'one of the two holds it, so it is that one');
        $change->grantToGroup('notes', $shared);
        $change->grantToGroup('notes', $ofSite);
        self::assertSame([false, 'os-apps.said.more-than-one'], [($said = $change->takeBackFrom('notes', AppAccessStore::ROLE, 'desk'))->done, $said->said]);
        self::assertCount(2, $this->install->store->grants('site-a'));

        $change = $this->install->as(Install::ADMIN_A)->change; // who is not told of the shared one
        self::assertSame('os-apps.said.taken-back', $change->takeBackFrom('notes', AppAccessStore::ROLE, 'desk')->said);
        self::assertSame([$shared], array_column($this->install->store->grants('site-a'), 'subject_id'));
        self::assertTrue($change->grantToGroupNamed('notes', 'desk')->done);
    }

    #[Test]
    public function a_group_is_made_named_and_filled(): void
    {
        $change = $this->install->change;
        $made = $change->createGroup('  Front Desk ', false);
        self::assertTrue($made->done);
        self::assertSame(['front-desk'], array_column($this->install->groups->all($this->install->visit->keeper() ?? self::fail('the admin keeps access'), 'site-a'), 'name'), 'as the store keeps names');

        self::assertSame('os-apps.said.group-name', $change->createGroup('Каса', false)->said);
        self::assertSame('os-apps.said.name-taken', $change->createGroup('front-desk', false)->said);
        self::assertSame('os-apps.said.not-yours', $change->createGroup('all-sites', true)->said, 'for every site: the owner\'s');
        self::assertSame('os-apps.said.member-in', $change->addMember($made->id, 'editor@a.test')->said);
        self::assertSame('os-apps.said.member-already', $change->addMember($made->id, 'editor@a.test')->said);
        self::assertSame('os-apps.said.no-such-person', $change->addMember($made->id, 'editor@b.test')->said);
        self::assertSame('os-apps.said.given os-apps.said.counts-when-restricted', $change->grantToGroupNamed('notes', 'Front Desk')->said, 'called as it was typed when it was made');
        $change->createGroup('kitchen', false);
        self::assertSame('os-apps.said.name-taken', $change->renameGroup($made->id, 'kitchen')->said);
        self::assertSame('os-apps.said.no-such-group', $change->renameGroup('no-such-id', 'kitchen')->said);
        self::assertSame('os-apps.said.group-renamed', $change->renameGroup($made->id, 'reception')->said);
        self::assertSame('os-apps.said.no-such-holder', $change->takeBackFrom('notes', AppAccessStore::ROLE, 'front-desk')->said, 'it is named otherwise now');
        self::assertSame('os-apps.said.taken-back', $change->takeBackFrom('notes', AppAccessStore::ROLE, ' Reception')->said);
        self::assertSame('os-apps.said.member-out', $change->removeMember($made->id, Install::EDITOR_A)->said);
        self::assertSame('os-apps.said.member-was-out', $change->removeMember($made->id, Install::EDITOR_A)->said);
    }
}
