<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Service;

use Semitexa\Core\Attribute\AsService;
use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\Core\Attribute\WorkerState;
use Semitexa\Core\Discovery\AttributeDiscovery;
use Semitexa\Core\Tool\AppAccessSubject;
use Semitexa\Core\Tool\AppSiteState;
use Semitexa\Core\Tool\AsApp;
use Semitexa\Core\Tool\ToolAudience;
use Semitexa\Core\Tool\ToolTenantScope;
use Semitexa\Os\Domain\Contract\OsSurfacePayloadInterface;
use Semitexa\Os\Pipeline\OsAdminGate;
use Semitexa\Platform\User\Application\Service\AppAccessStore;
use Semitexa\Platform\User\Application\Service\CurrentAppAccess;
use Semitexa\Platform\User\Domain\Enum\UserRole;

/**
 * Which apps of the code stand before a keeper of one site: the windows, the forms and the tools of
 * this package all ask here, so an app that is not shown is not named by a refusal either.
 *
 * The owner is shown every app. A site's admin is shown those of their site: of a module the site
 * has (core's {@see ToolTenantScope}, the rule of the launcher and of /mcp), or turned on for it by
 * the owner. A project's app that nobody gave this site is another client's, or nobody's yet.
 *
 * @phpstan-type Found array{app: AsApp, class: string}
 */
#[AsService]
final class SiteApps
{
    #[InjectAsReadonly]
    protected AppsVisit $visit;

    #[InjectAsReadonly]
    protected AppAccessStore $store;

    #[InjectAsReadonly]
    protected AttributeDiscovery $routes;

    #[WorkerState('Which module a class is of and which sites have it: derived from code and the environment; holds no request data.')]
    private ?ToolTenantScope $modules = null;

    /** @return array<array-key, Found> by name; one of digits alone (`2048`) is a number here, the app's own `name` is always a text */
    public function shownTo(AppAccessSubject $keeper, string $siteId): array
    {
        $apps = CurrentAppAccess::catalog()->apps();
        if ($keeper->owner) {
            return $apps;
        }
        $states = $this->store->states($siteId);

        return array_filter($apps, fn (array $found): bool => $found['app']->resolvedAllowed && !$found['app']->operatorOnly
            && ($this->isOfSite($found['class'], $siteId) || in_array($states[$found['app']->name] ?? null, [AppSiteState::On, AppSiteState::Restricted], true)));
    }

    /** @return Found|null */
    public function find(AppAccessSubject $keeper, string $siteId, string $name): ?array
    {
        return $this->shownTo($keeper, $siteId)[$name] ?? null;
    }

    /** The app a site has a say about, of those the keeper is shown; null for any other. */
    public function managed(AppAccessSubject $keeper, string $siteId, string $name): ?AsApp
    {
        $app = $this->find($keeper, $siteId, $name)['app'] ?? null;

        return $app !== null && AppAccessStore::managedBySites($app) ? $app : null;
    }

    /** Whether the module of $class is one this site has while it says nothing of its app. */
    public function isOfSite(string $class, string $siteId): bool
    {
        // One site has every module; the root site of more is `default` where modules are given out.
        return !$this->visit->hasSites() || ($this->modules ??= new ToolTenantScope())->moduleAllows($class, $siteId === '' ? 'default' : $siteId);
    }

    /** The ceiling of a role, which no site and no grant lifts: the console's own answer about the app's window. */
    public function roleOpens(UserRole $role, AsApp $app): bool
    {
        if ($role === UserRole::Member && $app->audience !== ToolAudience::Members) {
            return false;
        }
        $route = $this->routes->findRoute((string) parse_url($app->entry, PHP_URL_PATH), 'GET');
        $class = is_array($route) && is_string($route['class'] ?? null) ? $route['class'] : '';

        return $class === '' || !is_a($class, OsSurfacePayloadInterface::class, true) || OsAdminGate::roleOpens($role, $class);
    }
}
