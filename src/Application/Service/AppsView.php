<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Service;

use Semitexa\Core\Attribute\AsService;
use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\Core\Tool\AppAccessSubject;
use Semitexa\Core\Tool\AppSiteState;
use Semitexa\Core\Tool\AsApp;
use Semitexa\Os\Application\Service\OsSkillText;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\Platform\User\Application\Service\AppAccessStore;
use Semitexa\Platform\User\Application\Service\AppAccessSubjects;
use Semitexa\Platform\User\Application\Service\AppGroups;
use Semitexa\Platform\User\Application\Service\CurrentAppAccess;
use Semitexa\Platform\User\Application\Service\RoleStore;
use Semitexa\Platform\User\Domain\Contract\PlatformUserRepositoryInterface;
use Semitexa\Platform\User\Domain\Enum\UserRole;
use Semitexa\Platform\User\Domain\Model\PlatformUser;

/**
 * What the windows of this package show, read for one keeper on one site. It decides nothing: the
 * states and grants are AppAccessStore's, the groups AppGroups', and whether somebody opens an app
 * is the answer of the rule every door asks (CurrentAppAccess). What is not the keeper's is left out
 * or, where a row of theirs names it, called what it is and not by its name: a group the owner keeps,
 * the owner, an account of another site.
 *
 * @phpstan-type State array{value: string, label: string, tone: string}
 * @phpstan-type App array{name: string, title: string, summary: string, icon: string, managed: bool, why: ?string, state: State, people: int, groups: int}
 * @phpstan-type Holder array{type: string, id: string, label: string, known: bool, note: ?string, since: string, revoke: string}
 */
#[AsService]
final class AppsView
{
    /** What a site can say about an app, '' for nothing said, with the tone it is shown in. */
    public const array STATES = ['' => 'neutral', 'on' => 'success', 'restricted' => 'info', 'off' => 'warning'];

    /** Who changed something on a desktop install with sign-in off: {@see \Semitexa\Os\Auth\OsDesktopPrincipal}. */
    private const string DESKTOP = 'os-desktop';

    #[InjectAsReadonly]
    protected AppAccessStore $store;

    #[InjectAsReadonly]
    protected AppGroups $groups;

    #[InjectAsReadonly]
    protected RoleStore $roles;

    #[InjectAsReadonly]
    protected CurrentAppAccess $access;

    #[InjectAsReadonly]
    protected PlatformUserRepositoryInterface $users;

    #[InjectAsReadonly]
    protected SiteApps $apps;

    #[InjectAsReadonly]
    protected AppsVisit $visit;

    /**
     * The apps of the install by title: every one for the owner; for a site's admin those that are for their site.
     *
     * @return list<App>
     */
    public function apps(AppAccessSubject $keeper, string $siteId, OsWords $words): array
    {
        $states = $this->store->states($siteId);
        $held = [];
        foreach ($this->store->grants($siteId) as $grant) {
            $held[$grant['app']][$grant['subject_type']] = ($held[$grant['app']][$grant['subject_type']] ?? 0) + 1;
        }
        $rows = [];
        foreach ($this->apps->shownTo($keeper, $siteId) as ['app' => $app]) {
            $name = $app->name;
            $rows[] = self::row($name, $app, $states[$name] ?? null, $held[$name] ?? [], $words);
        }
        usort($rows, static fn (array $a, array $b): int => strnatcasecmp($a['title'], $b['title']));

        return $rows;
    }

    /**
     * One app and who holds it; null for one that is not in the keeper's list.
     *
     * @return array{app: App, code: string, entry: string, audience: string, holders: list<Holder>, history: list<string>, sites: list<array{site: string, state: State}>}|null
     */
    public function app(AppAccessSubject $keeper, string $siteId, string $name, OsWords $words): ?array
    {
        $found = $this->apps->find($keeper, $siteId, $name);
        if ($found === null) {
            return null;
        }
        $grants = $this->store->grants($siteId, $name);
        $held = array_count_values(array_column($grants, 'subject_type'));
        $names = $this->groupNames($keeper, $siteId);

        return [
            'app' => self::row($name, $found['app'], $this->store->states($siteId)[$name] ?? null, $held, $words),
            'code' => $found['class'],
            'entry' => $found['app']->entry,
            'audience' => $words->say('os-apps.audience.' . $found['app']->audience->value),
            'holders' => array_map(fn (array $grant): array => $this->holder($grant, $names, $keeper, $siteId, $words), $grants),
            'history' => array_map(fn (array $event): string => $this->change($event, $names, $keeper, $siteId, $words), $this->store->events($siteId, 10, $name)),
            'sites' => $keeper->owner ? self::otherSites($this->store->sites($keeper, $name), $siteId, $words) : [],
        ];
    }

    /**
     * The groups the keeper may grant $app to and that do not hold it yet, by id.
     *
     * @return array<string, string>
     */
    public function groupsToGrant(AppAccessSubject $keeper, string $siteId, string $app): array
    {
        $names = array_column($this->groups->all($keeper, $siteId), 'name', 'id');
        foreach ($this->store->grants($siteId, $app) as $grant) {
            unset($names[$grant['subject_id']]);
        }

        return $names;
    }

    /**
     * What an account of the site opens and why; null for one that is not the site's (the owner opens
     * everything and is asked about nowhere).
     *
     * @return array{id: string, name: string, email: string, role: string, status: ?string, apps: list<array{name: string, title: string, icon: string, opens: bool, why: string}>}|null
     */
    public function person(AppAccessSubject $keeper, string $siteId, string $accountId, OsWords $words): ?array
    {
        // Out of an address anything may come, and the store throws on what is no id.
        $isId = preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/Di', $accountId) === 1;
        $user = $isId && $this->store->isAccountOf($siteId, $accountId) ? $this->users->findById($accountId) : null;
        if ($user === null) {
            return null;
        }
        $states = $this->store->states($siteId);
        $grants = $this->store->grants($siteId);
        $groups = array_intersect_key($this->groupNames($keeper, $siteId), array_column($this->roles->rolesOf($user->getId(), $siteId), 'name', 'id'));
        $rows = [];
        foreach ($this->apps->shownTo($keeper, $siteId) as ['app' => $app, 'class' => $class]) {
            if (!AppAccessStore::managedBySites($app)) {
                continue;
            }
            $name = $app->name;
            [$opens, $why] = $this->answerFor($user, $siteId, $name, $app, $this->apps->isOfSite($class, $siteId), $states[$name] ?? null, $grants, $groups, $words);
            $rows[] = ['name' => $name, 'title' => OsSkillText::titleOf($name, $app->title), 'icon' => $app->icon, 'opens' => $opens, 'why' => $why];
        }
        usort($rows, static fn (array $a, array $b): int => [$b['opens'], mb_strtolower($a['title'])] <=> [$a['opens'], mb_strtolower($b['title'])]);

        return [
            'id' => $user->getId(), 'name' => $user->getDisplayName(), 'email' => $user->getEmail(), 'role' => $words->say('os.users.roles.' . $user->getRole()->value),
            'status' => $user->getStatus()->canAuthenticate() ? null : $words->say('os.users.statuses.' . $user->getStatus()->value), 'apps' => $rows,
        ];
    }

    /**
     * The groups the keeper keeps, each with the apps this site gives it.
     *
     * @return list<array{id: string, name: string, shared: bool, permits: bool, members: int, apps: list<string>}>
     */
    public function groups(AppAccessSubject $keeper, string $siteId): array
    {
        $apps = $this->appsOfGroups($keeper, $siteId);

        return array_map(fn (array $group): array => [
            'id' => $group['id'], 'name' => $group['name'], 'shared' => $group['shared'] && $this->visit->hasSites(), 'permits' => $group['permissions'] !== [],
            'members' => $group['members'], 'apps' => $apps[$group['id']] ?? [],
        ], $this->groups->all($keeper, $siteId));
    }

    /**
     * One group and who is in it; null for one the keeper does not keep.
     *
     * @return array{id: string, name: string, shared: bool, permissions: list<string>, members: list<array{id: string, name: string, email: string}>, elsewhere: int, apps: list<string>, history: list<string>}|null
     */
    public function group(AppAccessSubject $keeper, string $siteId, string $id, OsWords $words): ?array
    {
        $group = $this->groups->find($keeper, $siteId, $id);
        if ($group === null) {
            return null;
        }
        $members = array_map(static fn (PlatformUser $user): array => ['id' => $user->getId(), 'name' => $user->getDisplayName(), 'email' => $user->getEmail()], $this->groups->members($keeper, $siteId, $id));

        return [
            'id' => $group['id'], 'name' => $group['name'], 'shared' => $group['shared'] && $this->visit->hasSites(), 'permissions' => $group['permissions'],
            'members' => $members, 'elsewhere' => max(0, $group['members'] - count($members)), 'apps' => $this->appsOfGroups($keeper, $siteId)[$id] ?? [],
            'history' => array_map(fn (array $event): string => $this->change($event, [], $keeper, $siteId, $words), $this->store->events($siteId, 10, 'group:' . $id)),
        ];
    }

    /** @return State */
    public static function state(?AppSiteState $state, OsWords $words): array
    {
        $value = $state->value ?? '';

        return ['value' => $value, 'label' => $words->say('os-apps.states.' . ($value === '' ? 'default' : $value)), 'tone' => self::STATES[$value]];
    }

    /**
     * @param array<string, int> $held
     * @return App
     */
    private static function row(string $name, AsApp $app, ?AppSiteState $state, array $held, OsWords $words): array
    {
        return [
            'name' => $name, 'title' => OsSkillText::titleOf($name, $app->title), 'summary' => OsSkillText::summaryOf($name, $app->summary ?? ''), 'icon' => $app->icon,
            'managed' => AppAccessStore::managedBySites($app),
            'why' => match (true) {
                !$app->resolvedAllowed => $words->say('os-apps.unmanaged.not-allowed'),
                $app->operatorOnly => $words->say('os-apps.unmanaged.operator'),
                $app->essential => $words->say('os-apps.unmanaged.essential'),
                default => null,
            },
            'state' => self::state($state, $words),
            'people' => $held[AppAccessStore::USER] ?? 0,
            'groups' => $held[AppAccessStore::ROLE] ?? 0,
        ];
    }

    /**
     * @param array{app: string, subject_type: string, subject_id: string, created_by: string, created_at: string} $grant
     * @param array<string, ?string> $names
     * @return Holder
     */
    private function holder(array $grant, array $names, AppAccessSubject $keeper, string $siteId, OsWords $words): array
    {
        $id = $grant['subject_id'];
        $isGroup = $grant['subject_type'] === AppAccessStore::ROLE;
        $label = $isGroup ? self::groupLabel($id, $names, $words) : $this->personLabel($id, $keeper, $siteId, $words);

        return [
            'type' => $grant['subject_type'], 'id' => $id, 'label' => $label,
            'known' => $isGroup ? isset($names[$id]) : $this->store->isAccountOf($siteId, $id), // whether they have a page here to lead to
            'note' => $isGroup && isset($names[$id]) ? $words->say('os-apps.group') : null,
            'since' => $words->say('os-apps.given', ['who' => $this->personLabel($grant['created_by'], $keeper, $siteId, $words), 'at' => $words->when(new \DateTimeImmutable($grant['created_at'], new \DateTimeZone('UTC')))]),
            'revoke' => $words->say('os-apps.take-back-from', ['who' => $label]),
        ];
    }

    /**
     * @param array{app: string, action: string, detail: string, actor_id: string, occurred_at: string} $event
     * @param array<string, ?string> $names
     */
    private function change(array $event, array $names, AppAccessSubject $keeper, string $siteId, OsWords $words): string
    {
        [$type, $id] = [...explode(':', $event['detail'], 2), ''];
        $what = match (true) {
            $event['action'] === 'state' => $words->say('os-apps.did.state', ['state' => self::state(AppSiteState::tryFrom($event['detail']), $words)['label']]),
            in_array($event['action'], ['grant', 'revoke', 'forget'], true) => $words->say('os-apps.did.' . $event['action'], [
                'who' => match (true) {
                    $type !== AppAccessStore::ROLE => $this->personLabel($id, $keeper, $siteId, $words),
                    isset($names[$id]) => $words->say('os-apps.group-named', ['group' => $names[$id]]),
                    default => self::groupLabel($id, $names, $words),
                },
            ]),
            in_array($event['action'], ['group-create', 'group-rename'], true) => $words->say('os-apps.did.' . $event['action'], ['group' => $event['detail']]),
            in_array($event['action'], ['member-add', 'member-remove'], true) => $words->say('os-apps.did.' . $event['action'], ['who' => $this->personLabel($id, $keeper, $siteId, $words)]),
            default => $event['action'] . ' ' . $event['detail'],
        };

        return $words->when(new \DateTimeImmutable($event['occurred_at'], new \DateTimeZone('UTC'))) . ' · ' . $what . ' · ' . $this->personLabel($event['actor_id'], $keeper, $siteId, $words);
    }

    /** Whoever a row names: by address to the owner, and to an admin only an account of their site. */
    private function personLabel(string $id, AppAccessSubject $keeper, string $siteId, OsWords $words): string
    {
        $known = match (true) {
            $id === '' => 'os-apps.site-token',
            $id === self::DESKTOP => 'os-apps.this-machine',
            $id === AppAccessStore::CLI_ACTOR, str_starts_with($id, AppAccessStore::CLI_ACTOR . ':'), $id === AppAccessStore::CLEANUP => 'os-apps.the-console',
            default => null,
        };
        if ($known !== null) {
            return $words->say($known);
        }
        $user = $this->users->findById($id);

        return match (true) {
            $user === null => $words->say('os-apps.gone-account'),
            $keeper->owner, $this->store->isAccountOf($siteId, $id) => $user->getEmail(),
            $user->isOwner() => $words->say('os-apps.the-owner'),
            default => $words->say('os-apps.other-account'),
        };
    }

    /** @param array<string, ?string> $names */
    private static function groupLabel(string $id, array $names, OsWords $words): string
    {
        return $names[$id] ?? $words->say(array_key_exists($id, $names) ? 'os-apps.owners-group' : 'os-apps.gone-group');
    }

    /** @return array<string, ?string> the groups an app of the site may be given to, by id; null for the name of one that is not the keeper's */
    private function groupNames(AppAccessSubject $keeper, string $siteId): array
    {
        return array_column($this->groups->all($keeper, $siteId), 'name', 'id') + array_fill_keys(array_column($this->roles->all($siteId), 'id'), null);
    }

    /** @return array<string, list<string>> the titles of the apps granted to each group on the site */
    private function appsOfGroups(AppAccessSubject $keeper, string $siteId): array
    {
        $shown = $this->apps->shownTo($keeper, $siteId);
        $apps = [];
        foreach ($this->store->grants($siteId) as $grant) {
            $app = $shown[$grant['app']]['app'] ?? null;
            // A grant of an app that is gone from the code stays readable to the owner.
            if ($grant['subject_type'] === AppAccessStore::ROLE && ($app !== null || $keeper->owner)) {
                $apps[$grant['subject_id']][] = OsSkillText::titleOf($grant['app'], $app?->title);
            }
        }

        return $apps;
    }

    /**
     * @param array<string, AppSiteState> $sites
     * @return list<array{site: string, state: State}>
     */
    private static function otherSites(array $sites, string $siteId, OsWords $words): array
    {
        $rows = [];
        foreach ($sites as $site => $state) {
            if ((string) $site !== $siteId) {
                $rows[] = ['site' => (string) $site === '' ? $words->say('os-apps.root-site') : (string) $site, 'state' => self::state($state, $words)];
            }
        }

        return $rows;
    }

    /**
     * @param list<array{app: string, subject_type: string, subject_id: string, created_by: string, created_at: string}> $grants
     * @param array<string, ?string> $groups those the person is in
     * @return array{bool, string}
     */
    private function answerFor(PlatformUser $user, string $siteId, string $name, AsApp $app, bool $ofSite, ?AppSiteState $state, array $grants, array $groups, OsWords $words): array
    {
        if (!$user->getStatus()->canAuthenticate()) {
            return [false, $words->say('os-apps.because.no-sign-in')];
        }
        if (!$this->apps->roleOpens($user->getRole(), $app)) {
            return [false, $words->say('os-apps.because.' . ($user->getRole() === UserRole::Member ? 'staff-only' : 'not-for-role'))];
        }
        $opens = $this->access->decideAs($name, AppAccessSubjects::forUser($user, $siteId, true), $siteId)->opens($ofSite);
        if ($state !== AppSiteState::Restricted) {
            return [$opens, $words->say('os-apps.because.' . ($state === null ? ($ofSite ? 'default' : 'not-of-site') : $state->value))];
        }
        if ($user->getRole() === UserRole::Admin) {
            return [$opens, $words->say('os-apps.because.admin')];
        }
        $through = [];
        foreach ($grants as $grant) {
            if ($grant['app'] !== $name) {
                continue;
            }
            if ($grant['subject_type'] === AppAccessStore::USER && $grant['subject_id'] === $user->getId()) {
                return [$opens, $words->say('os-apps.because.granted')];
            }
            if ($grant['subject_type'] === AppAccessStore::ROLE && array_key_exists($grant['subject_id'], $groups)) {
                $through[] = self::groupLabel($grant['subject_id'], $groups, $words);
            }
        }

        return [$opens, $through === [] ? $words->say('os-apps.because.not-granted') : $words->say('os-apps.because.group', ['groups' => implode(', ', array_unique($through))])];
    }
}
