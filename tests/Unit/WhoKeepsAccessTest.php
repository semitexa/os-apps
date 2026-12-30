<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Semitexa\Auth\Context\AuthContextStore;
use Semitexa\Core\Auth\ActsForAccountInterface;
use Semitexa\Core\Auth\AuthenticatableInterface;
use Semitexa\Core\Lifecycle\CurrentRequestStore;
use Semitexa\Core\Tool\AppSiteState;
use Semitexa\OsApps\Tests\Support\Install;
use Semitexa\Platform\User\Application\Service\AppAccessStore;

/** tk-os-apps-package: every change of the windows and the tools goes through one door, and who may pass it. */
final class WhoKeepsAccessTest extends TestCase
{
    private Install $install;

    protected function setUp(): void
    {
        $this->install = new Install();
    }

    protected function tearDown(): void
    {
        $this->install->close();
    }

    #[Test]
    #[TestWith([Install::EDITOR_A])]
    #[TestWith([Install::MEMBER_A])]
    #[TestWith([Install::EDITOR_B])]
    #[TestWith([null])]
    public function nobody_but_an_admin_and_the_owner_changes_anything(?string $id): void
    {
        $group = $this->install->roles->create('site-a', 'desk', []);
        $id === null ? $this->install->nobody() : $this->install->as($id);

        $change = $this->install->change;
        foreach ([
            $change->setState('notes', 'off'), $change->grantToPerson('notes', 'editor@a.test'), $change->grantToGroup('notes', $group), $change->grantToGroupNamed('notes', 'desk'),
            $change->takeBack('notes', AppAccessStore::USER, Install::EDITOR_A), $change->takeBackFrom('notes', AppAccessStore::USER, 'editor@a.test'),
            $change->createGroup('mine', false), $change->renameGroup($group, 'mine'), $change->addMember($group, 'editor@a.test'), $change->removeMember($group, Install::EDITOR_A),
        ] as $answer) {
            self::assertSame([false, 'os-apps.said.not-yours'], [$answer->done, $answer->said]);
        }
        self::assertSame([], $this->install->store->events('site-a'));
    }

    #[Test]
    public function an_admin_gives_and_takes_back_and_only_the_owner_sets_the_state(): void
    {
        $change = $this->install->as(Install::ADMIN_A)->change;

        self::assertSame('os-apps.said.owner-sets-state', $change->setState('notes', 'restricted')->said);
        self::assertTrue($change->grantToPerson('notes', ' Editor@A.test ')->done);
        self::assertSame([Install::EDITOR_A], array_column($this->install->store->grants('site-a', 'notes'), 'subject_id'));
        self::assertTrue($change->takeBackFrom('notes', AppAccessStore::USER, ' EDITOR@a.test')->done);
        self::assertSame([], $this->install->store->grants('site-a'));

        self::assertTrue($this->install->as(Install::OWNER)->change->setState('notes', 'restricted')->done);
        self::assertSame(['notes' => AppSiteState::Restricted], $this->install->store->states('site-a'));
        self::assertTrue($change->setState('notes', '')->done, 'and takes the word back');
        self::assertSame([], $this->install->store->states('site-a'));
    }

    #[Test]
    public function an_admin_whose_apps_window_the_site_turned_off_changes_nothing_through_a_form_either(): void
    {
        $this->install->as(Install::OWNER)->change->setState('Apps', 'off');

        self::assertSame('os-apps.said.not-yours', $this->install->as(Install::ADMIN_A)->change->grantToPerson('notes', 'editor@a.test')->said);
        self::assertTrue($this->install->as(Install::OWNER)->change->grantToPerson('notes', 'editor@a.test')->done, 'the owner opens every app');
    }

    #[Test]
    public function a_personal_token_of_the_owner_is_no_owner(): void
    {
        AuthContextStore::setUser(new class implements AuthenticatableInterface, ActsForAccountInterface {
            public function getId(): string { return 'token-1'; }
            public function getAuthIdentifierName(): string { return 'token_id'; }
            public function getAuthIdentifier(): string { return 'token-1'; }
            public function actingAccountId(): string { return Install::OWNER; }
        });

        self::assertSame('os-apps.said.not-yours', $this->install->change->setState('notes', 'off')->said);
    }

    #[Test]
    public function with_no_sign_in_the_person_at_the_machine_keeps_access_and_a_job_does_not(): void
    {
        $this->install->close();
        $this->install = new Install(signIn: false);

        self::assertTrue($this->install->visit->keeper()?->owner);
        self::assertTrue($this->install->change->setState('notes', 'restricted')->done);

        CurrentRequestStore::clear(); // a worker: nobody sits there
        self::assertNull($this->install->visit->keeper());
        self::assertSame('os-apps.said.not-yours', $this->install->change->setState('notes', 'off')->said);
    }

    #[Test]
    public function a_request_that_lost_its_site_keeps_nothing_not_even_for_the_owner(): void
    {
        $this->install->close();
        $this->install = new Install(site: null);

        self::assertNull($this->install->as(Install::OWNER)->visit->keeper());
        self::assertSame('os-apps.said.not-yours', $this->install->change->setState('notes', 'off')->said);
        self::assertSame([], $this->install->store->states(''));
    }
}
