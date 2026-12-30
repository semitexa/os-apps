<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Resource\Response;

use Semitexa\Core\Attribute\AsResource;
use Semitexa\Core\Contract\ResourceInterface;
use Semitexa\Os\Application\Service\OsWords;
use Semitexa\OsApps\Application\Service\AppsView;
use Semitexa\Ssr\Application\Service\Http\Response\HtmlResponse;

/**
 * The pages of the Apps app: the apps, one app, a person, the groups, one group.
 *
 * @phpstan-import-type App from AppsView
 * @phpstan-import-type Holder from AppsView
 * @phpstan-import-type State from AppsView
 */
#[AsResource(handle: 'os-apps', template: '@project-layouts-os-apps/pages/apps.html.twig')]
final class AppsResource extends HtmlResponse implements ResourceInterface
{
    /** @param list<App> $apps */
    public function asList(OsWords $words, array $apps, ?string $site, ?string $missing = null): static
    {
        return $this->page('list', $words, $words->say('os.skills.apps.title'))->with('apps', $apps)->with('site', $site)
            ->with('missing', $missing === null ? null : $words->html('os-apps.missing-app', [], ['name' => '<code>' . OsWords::escaped($missing) . '</code>']));
    }

    /**
     * @param array{app: App, code: string, entry: string, audience: string, holders: list<Holder>, history: list<string>, sites: list<array{site: string, state: State}>} $one
     * @param bool $hasGroups whether a group is left to give it to
     */
    public function asApp(OsWords $words, array $one, bool $owner, bool $hasGroups): static
    {
        return $this->page('app', $words, $one['app']['title'], ['app' => $one['app']['title']])->with('one', $one)->with('owner', $owner)->with('hasGroups', $hasGroups);
    }

    /** @param array{id: string, name: string, email: string, role: string, status: ?string, apps: list<array{name: string, title: string, icon: string, opens: bool, why: string}>} $person */
    public function asPerson(OsWords $words, array $person): static
    {
        return $this->page('person', $words, $person['name'])->with('person', $person);
    }

    public function asNoPerson(OsWords $words): static
    {
        return $this->page('none', $words, $words->say('os-apps.missing-person'))->with('why', $words->say('os-apps.missing-person-why'));
    }

    /**
     * @param list<array{id: string, name: string, shared: bool, permits: bool, members: int, apps: list<string>}> $groups
     * @param bool $forEverySite whether a group made here is one of every site: so it is on the root site of an install with more
     */
    public function asGroups(OsWords $words, array $groups, bool $forEverySite, bool $missing = false): static
    {
        return $this->page('groups', $words, $words->say('os-apps.groups'))->with('groups', $groups)->with('forEverySite', $forEverySite)->with('missing', $missing);
    }

    /** @param array{id: string, name: string, shared: bool, permissions: list<string>, members: list<array{id: string, name: string, email: string}>, elsewhere: int, apps: list<string>, history: list<string>} $group */
    public function asGroup(OsWords $words, array $group): static
    {
        return $this->page('group', $words, $group['name'], ['group' => $group['name']])->with('group', $group);
    }

    /** Nobody who keeps access here: with no sign-in to tell, or a request that lost its site. */
    public function asNobody(OsWords $words): static
    {
        return $this->page('none', $words, $words->say('os.skills.apps.title'))->with('why', $words->say('os-apps.nobody'));
    }

    public function afterAChange(bool $changed): static
    {
        return $this->with('changed', $changed);
    }

    /** @param array<string, string> $blanks what the texts of the page name */
    private function page(string $page, OsWords $words, string $title, array $blanks = []): static
    {
        return $this->with('page', $page)->with('words', $words->under('os-apps.', $blanks))->with('title', $title);
    }
}
