<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Service;

use Semitexa\Core\Attribute\AsService;
use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\Core\Log\StaticLoggerBridge;
use Semitexa\Core\Tool\AppAccessSubject;
use Semitexa\Core\Tool\AppSiteState;
use Semitexa\Os\Application\Service\OsSkillText;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\OsApps\Domain\Model\AppsAnswer;
use Semitexa\Platform\User\Application\Db\MySQL\Repository\PlatformUserRepository;
use Semitexa\Platform\User\Application\Service\AppAccessStore;
use Semitexa\Platform\User\Application\Service\AppGroups;
use Semitexa\Platform\User\Application\Service\CurrentAppAccess;
use Semitexa\Platform\User\Domain\Contract\PlatformUserRepositoryInterface;
use Semitexa\Platform\User\Domain\Enum\UserRole;
use Semitexa\Platform\User\Domain\Exception\AppAccessRefusedException;
use Semitexa\Platform\User\Domain\Model\PlatformUser;

/**
 * Every change the windows and the tools of this package make, in one place: it finds what was named,
 * lets AppAccessStore and AppGroups decide and write, and says what came of it in the console's language.
 *
 * Whether this person may is asked of {@see AppsVisit::keeperOfOpenApp()} on every call, and again by the store that writes.
 */
#[AsService]
final class AppsChange
{
    #[InjectAsReadonly]
    protected AppsVisit $visit;

    #[InjectAsReadonly]
    protected SiteApps $apps;

    #[InjectAsReadonly]
    protected AppAccessStore $store;

    #[InjectAsReadonly]
    protected AppGroups $groups;

    #[InjectAsReadonly]
    protected PlatformUserRepositoryInterface $users;

    /** @param string $state `on`, `off`, `restricted`, or '' to take the site's word back */
    public function setState(string $app, string $state): AppsAnswer
    {
        return $this->asKeeper(function (AppAccessSubject $keeper, string $siteId, OsWords $words) use ($app, $state): AppsAnswer {
            if (!$keeper->owner) {
                return AppsAnswer::refused($words->say('os-apps.said.owner-sets-state'));
            }
            $word = AppSiteState::tryFrom($state);
            if (($word === null && $state !== '') || $this->apps->managed($keeper, $siteId, $app) === null) {
                return AppsAnswer::refused($words->say('os-apps.said.no-such-app'));
            }
            $changed = $this->store->setState($keeper, $siteId, $app, $word);

            return AppsAnswer::done($words->say($changed ? 'os-apps.said.state' : 'os-apps.said.state-already', [
                'app' => self::titleOf($app), 'state' => AppsView::state($word, $words)['label'],
            ]), $app);
        });
    }

    /** Give an app to the account of the site that has this address. */
    public function grantToPerson(string $app, string $email): AppsAnswer
    {
        return $this->asKeeper(function (AppAccessSubject $keeper, string $siteId, OsWords $words) use ($app, $email): AppsAnswer {
            $found = $this->apps->managed($keeper, $siteId, $app);
            if ($found === null) {
                return AppsAnswer::refused($words->say('os-apps.said.no-such-app'));
            }
            $user = $this->account($siteId, $email);
            if ($user === null) {
                return AppsAnswer::refused($words->say('os-apps.said.no-such-person', ['email' => $email]));
            }
            // A grant lifts nobody over their role: said here, or "was given" would name an app that stays shut.
            if (!$this->apps->roleOpens($user->getRole(), $found)) {
                return AppsAnswer::refused($words->say('os-apps.said.' . ($user->getRole() === UserRole::Member ? 'staff-only' : 'not-for-role'), ['app' => self::titleOf($app), 'who' => $user->getEmail()]));
            }

            return $this->granted($this->store->grant($keeper, $siteId, $app, AppAccessStore::USER, $user->getId()), $app, $user->getEmail(), $siteId, $words);
        });
    }

    /** Give an app to a group this keeper keeps: a group that is not theirs is not named to them, here neither. */
    public function grantToGroup(string $app, string $groupId): AppsAnswer
    {
        return $this->asKeeper(function (AppAccessSubject $keeper, string $siteId, OsWords $words) use ($app, $groupId): AppsAnswer {
            if ($this->apps->managed($keeper, $siteId, $app) === null) {
                return AppsAnswer::refused($words->say('os-apps.said.no-such-app'));
            }
            $group = $this->groups->find($keeper, $siteId, $groupId);
            if ($group === null) {
                return AppsAnswer::refused($words->say('os-apps.said.no-such-group'));
            }

            return $this->granted($this->store->grant($keeper, $siteId, $app, AppAccessStore::ROLE, $groupId), $app, $group['name'], $siteId, $words);
        });
    }

    /** Take an app back from whoever holds it on this site: a person or a group, by id. */
    public function takeBack(string $app, string $type, string $id): AppsAnswer
    {
        return $this->asKeeper(function (AppAccessSubject $keeper, string $siteId, OsWords $words) use ($app, $type, $id): AppsAnswer {
            if ($this->apps->find($keeper, $siteId, $app) === null) {
                return AppsAnswer::refused($words->say('os-apps.said.no-such-app'));
            }
            $done = $this->store->revoke($keeper, $siteId, $app, $type, $id);

            return AppsAnswer::done($words->say($done ? 'os-apps.said.taken-back' : 'os-apps.said.not-held', ['app' => self::titleOf($app)]), $app);
        });
    }

    /** The same by what people call the holder: an address, or the name of a group. Two groups of one name are told apart in the window alone. */
    public function takeBackFrom(string $app, string $type, string $who): AppsAnswer
    {
        return $this->asKeeper(function (AppAccessSubject $keeper, string $siteId, OsWords $words) use ($app, $type, $who): AppsAnswer {
            if ($this->apps->find($keeper, $siteId, $app) === null) {
                return AppsAnswer::refused($words->say('os-apps.said.no-such-app'));
            }
            $who = $type === AppAccessStore::ROLE ? self::groupName($who) : PlatformUserRepository::normalizeEmail($who);
            // Whoever holds it is looked for, not the account of the site: a grant may outlive a move to another site.
            $holders = [];
            foreach ($this->store->grants($siteId, $app) as $grant) {
                $isTheirs = $grant['subject_type'] === $type && ($type === AppAccessStore::ROLE
                    ? ($this->groups->find($keeper, $siteId, $grant['subject_id'])['name'] ?? null) === $who
                    : $this->users->findById($grant['subject_id'])?->getEmail() === $who);
                if ($isTheirs) {
                    $holders[] = $grant['subject_id'];
                }
            }

            return match (count($holders)) {
                0 => AppsAnswer::refused($words->say('os-apps.said.no-such-holder', ['app' => self::titleOf($app), 'who' => $who])),
                1 => $this->takeBack($app, $type, $holders[0]),
                default => AppsAnswer::refused($words->say('os-apps.said.more-than-one', ['who' => $who])),
            };
        });
    }

    /** {@see grantToGroup()} by the group's name. */
    public function grantToGroupNamed(string $app, string $name): AppsAnswer
    {
        return $this->asKeeper(function (AppAccessSubject $keeper, string $siteId, OsWords $words) use ($app, $name): AppsAnswer {
            $name = self::groupName($name);
            $named = array_values(array_filter($this->groups->all($keeper, $siteId), static fn (array $group): bool => $group['name'] === $name));

            return match (count($named)) {
                0 => AppsAnswer::refused($words->say('os-apps.said.no-such-group')),
                1 => $this->grantToGroup($app, $named[0]['id']),
                default => AppsAnswer::refused($words->say('os-apps.said.more-than-one', ['who' => $name])),
            };
        });
    }

    public function createGroup(string $name, bool $shared): AppsAnswer
    {
        return $this->asKeeper(function (AppAccessSubject $keeper, string $siteId, OsWords $words) use ($name, $shared): AppsAnswer {
            $name = self::groupName($name);
            if ($shared && !$keeper->owner) {
                return AppsAnswer::refused($words->say('os-apps.said.not-yours'));
            }
            try {
                return AppsAnswer::done($words->say('os-apps.said.group-made', ['group' => $name]), $this->groups->create($keeper, $siteId, $name, $shared));
            } catch (AppAccessRefusedException) {
                // What is left to refuse is a name that is taken, maybe by a group this keeper is not told of.
                return AppsAnswer::refused($words->say('os-apps.said.name-taken', ['group' => $name]));
            }
        });
    }

    public function renameGroup(string $id, string $name): AppsAnswer
    {
        return $this->asKeeper(function (AppAccessSubject $keeper, string $siteId, OsWords $words) use ($id, $name): AppsAnswer {
            $name = self::groupName($name);
            if ($this->groups->find($keeper, $siteId, $id) === null) {
                return AppsAnswer::refused($words->say('os-apps.said.no-such-group'));
            }
            try {
                return AppsAnswer::done($words->say($this->groups->rename($keeper, $siteId, $id, $name) ? 'os-apps.said.group-renamed' : 'os-apps.said.group-named-so', ['group' => $name]), $id);
            } catch (AppAccessRefusedException) {
                return AppsAnswer::refused($words->say('os-apps.said.name-taken', ['group' => $name]));
            }
        });
    }

    /** Put the account of the site that has this address in a group. */
    public function addMember(string $groupId, string $email): AppsAnswer
    {
        return $this->asKeeper(function (AppAccessSubject $keeper, string $siteId, OsWords $words) use ($groupId, $email): AppsAnswer {
            $user = $this->account($siteId, $email);
            if ($user === null) {
                return AppsAnswer::refused($words->say('os-apps.said.no-such-person', ['email' => $email]));
            }
            $added = $this->groups->addMember($keeper, $siteId, $groupId, $user->getId());

            return AppsAnswer::done($words->say($added ? 'os-apps.said.member-in' : 'os-apps.said.member-already', ['who' => $user->getEmail()]), $groupId);
        });
    }

    public function removeMember(string $groupId, string $accountId): AppsAnswer
    {
        return $this->asKeeper(function (AppAccessSubject $keeper, string $siteId, OsWords $words) use ($groupId, $accountId): AppsAnswer {
            $done = $this->groups->removeMember($keeper, $siteId, $groupId, $accountId);

            return AppsAnswer::done($words->say($done ? 'os-apps.said.member-out' : 'os-apps.said.member-was-out'), $groupId);
        });
    }

    /** @param \Closure(AppAccessSubject, string, OsWords): AppsAnswer $change */
    private function asKeeper(\Closure $change): AppsAnswer
    {
        $words = OsWords::ofConsole();
        $keeper = $this->visit->keeperOfOpenApp();
        $siteId = $this->visit->siteId();
        if ($keeper === null || $siteId === null) {
            return AppsAnswer::refused($words->say('os-apps.said.not-yours'));
        }
        try {
            return $change($keeper, $siteId, $words);
        } catch (AppAccessRefusedException $e) {
            // The store's own reason, in English: something changed since the page was drawn.
            return AppsAnswer::refused($words->say('os-apps.said.refused', ['why' => $e->getMessage()]));
        } catch (\InvalidArgumentException) {
            return AppsAnswer::refused($words->say('os-apps.said.group-name'));
        } catch (\Throwable $e) {
            StaticLoggerBridge::error('os-apps', 'A change of app access failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return AppsAnswer::refused($words->say('os-apps.said.failed'));
        }
    }

    private function granted(bool $new, string $app, string $who, string $siteId, OsWords $words): AppsAnswer
    {
        $said = $words->say($new ? 'os-apps.said.given' : 'os-apps.said.held-already', ['app' => self::titleOf($app), 'who' => $who]);
        // Only a restricted app asks who holds it: elsewhere the grant waits, and that is worth a word.
        if (($this->store->states($siteId)[$app] ?? null) !== AppSiteState::Restricted) {
            $said .= ' ' . $words->say('os-apps.said.counts-when-restricted');
        }

        return AppsAnswer::done($said, $app);
    }

    private function account(string $siteId, string $email): ?PlatformUser
    {
        $email = PlatformUserRepository::normalizeEmail($email);
        $user = $email === '' ? null : $this->users->findByEmail($email, $this->visit->hasSites() ? $siteId : null);

        return $user !== null && $this->store->isAccountOf($siteId, $user->getId()) ? $user : null;
    }

    private static function titleOf(string $app): string
    {
        return OsSkillText::titleOf($app, CurrentAppAccess::catalog()->find($app)?->title);
    }

    /** What people type for a name, as the store keeps names: `Front desk` is `front-desk`. */
    private static function groupName(string $typed): string
    {
        return (string) preg_replace('/\s+/u', '-', mb_strtolower(trim($typed)));
    }
}
