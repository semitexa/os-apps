<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Tests\Support;

use Semitexa\Auth\Context\AuthContextStore;
use Semitexa\Core\Discovery\AttributeDiscovery;
use Semitexa\Core\Discovery\RouteRegistry;
use Semitexa\Core\HttpResponse;
use Semitexa\Core\Lifecycle\CurrentRequestStore;
use Semitexa\Core\Request;
use Semitexa\Core\Tenant\DefaultTenantContext;
use Semitexa\Core\Tenant\Layer\TenantLayerInterface;
use Semitexa\Core\Tenant\Layer\TenantLayerValueInterface;
use Semitexa\Core\Tenant\TenancyBootstrapperInterface;
use Semitexa\Core\Tenant\TenantContextInterface;
use Semitexa\Core\Tenant\TenantContextStoreInterface;
use Semitexa\Core\Tool\AppCatalog;
use Semitexa\Core\Tool\AsApp;
use Semitexa\Core\Tool\ToolAudience;
use Semitexa\Core\Tool\ToolTenantScope;
use Semitexa\Orm\Domain\Model\ConnectionConfig;
use Semitexa\Orm\OrmManager;
use Semitexa\Os\Application\Service\OsAuthPolicy;
use Semitexa\Os\Domain\Contract\OsContentSurfaceInterface;
use Semitexa\Os\Domain\Contract\OsMemberSurfaceInterface;
use Semitexa\Os\Domain\Contract\OsStaffSurfaceInterface;
use Semitexa\Os\Domain\Enum\WindowMode;
use Semitexa\OsApps\Application\Service\AppsApp;
use Semitexa\OsApps\Application\Service\AppsChange;
use Semitexa\OsApps\Application\Service\AppsView;
use Semitexa\OsApps\Application\Service\AppsVisit;
use Semitexa\OsApps\Application\Service\SiteApps;
use Semitexa\Platform\User\Application\Service\AppAccessStore;
use Semitexa\Platform\User\Application\Service\AppGroups;
use Semitexa\Platform\User\Application\Service\CurrentAppAccess;
use Semitexa\Platform\User\Application\Service\RequestSite;
use Semitexa\Platform\User\Application\Service\RoleStore;
use Semitexa\Platform\User\Application\Service\StoredAppAccess;
use Semitexa\Platform\User\Auth\UserPrincipal;
use Semitexa\Platform\User\Domain\Contract\PlatformUserRepositoryInterface;
use Semitexa\Platform\User\Domain\Enum\UserRole;
use Semitexa\Platform\User\Domain\Model\PlatformUser;
use Semitexa\Ssr\Application\Service\I18n\Translator;

/**
 * A small install in memory: two sites, an owner, an admin, an editor and members, apps of its own
 * beside Apps, and the services of this package over the real stores of semitexa/platform-user.
 * Of the apps `books` is in a module of site-b and of the root site, and `draft` in one given to no site.
 */
final class Install
{
    public const string OWNER = '019f0000-0000-7000-8000-000000000001';
    public const string ADMIN_A = '019f0000-0000-7000-8000-0000000000a1';
    public const string EDITOR_A = '019f0000-0000-7000-8000-0000000000a2';
    public const string MEMBER_A = '019f0000-0000-7000-8000-0000000000a3';
    public const string EDITOR_B = '019f0000-0000-7000-8000-0000000000b2';

    public readonly OrmManager $orm;
    public readonly AppAccessStore $store;
    public readonly RoleStore $roles;
    public readonly AppGroups $groups;
    public readonly AppsVisit $visit;
    public readonly AppsView $view;
    public readonly AppsChange $change;
    public readonly People $people;
    public readonly SiteApps $apps;

    /** @var list<array{\ReflectionProperty, mixed}> */
    private array $statics = [];

    /**
     * @param string|null $site the site of the request: '' for the root one, null for a lost one
     * @param bool $signIn whether the console asks for one, as on the web; without it, it serves the person at the machine
     * @param bool $sites whether the install has more sites than one
     * @param list<class-string> $more apps besides the usual ones
     */
    public function __construct(?string $site = 'site-a', bool $signIn = true, bool $sites = true, array $more = [])
    {
        foreach ([AuthContextStore::class, \Semitexa\Core\Lifecycle\CarriedContext::class, StoredAppAccess::class, AppAccessStore::class, CurrentAppAccess::class, CurrentRequestStore::class, \Semitexa\Core\Lifecycle\PerRequestStateRegistry::class, \Semitexa\Core\Support\CoroutineLocal::class, \Semitexa\Core\Log\StaticLoggerBridge::class, Translator::class] as $class) {
            foreach ((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_STATIC) as $property) {
                $this->statics[] = [$property, $property->getValue()];
            }
        }
        StoredAppAccess::clear();
        Translator::setPackageLocaleDirs([]); // whatever pack another test loaded: here a text is its key
        Translator::reset();
        $this->orm = new OrmManager(config: new ConnectionConfig(driver: 'sqlite', sqliteMemory: true));
        foreach ([
            'CREATE TABLE platform_role (id VARCHAR(36) PRIMARY KEY, tenant_id VARCHAR(64) NOT NULL, name VARCHAR(64) NOT NULL, permissions TEXT NOT NULL, created_at DATETIME NOT NULL, UNIQUE (tenant_id, name))',
            'CREATE TABLE platform_user_role (id VARCHAR(36) PRIMARY KEY, user_id VARCHAR(36) NOT NULL, role_id VARCHAR(36) NOT NULL, created_at DATETIME NOT NULL, UNIQUE (user_id, role_id))',
            'CREATE TABLE platform_app_site (id VARCHAR(36) PRIMARY KEY, tenant_id VARCHAR(64) NOT NULL, app VARCHAR(128) NOT NULL, state VARCHAR(16) NOT NULL, updated_by VARCHAR(36) NOT NULL, updated_at DATETIME NOT NULL, UNIQUE (tenant_id, app))',
            'CREATE TABLE platform_app_grant (id VARCHAR(36) PRIMARY KEY, tenant_id VARCHAR(64) NOT NULL, app VARCHAR(128) NOT NULL, subject_type VARCHAR(8) NOT NULL, subject_id VARCHAR(36) NOT NULL, created_by VARCHAR(36) NOT NULL, created_at DATETIME NOT NULL, UNIQUE (tenant_id, app, subject_type, subject_id))',
            'CREATE TABLE platform_app_access_event (id VARCHAR(36) PRIMARY KEY, tenant_id VARCHAR(64) NOT NULL, app VARCHAR(128) NOT NULL, action VARCHAR(16) NOT NULL, detail VARCHAR(64) NOT NULL, actor_id VARCHAR(36) NOT NULL, occurred_at DATETIME NOT NULL, seq BIGINT NOT NULL)',
        ] as $ddl) {
            $this->orm->getAdapter()->execute($ddl);
        }
        $catalog = new AppCatalog(classes: [AppsApp::class, NotesApp::class, ReadingApp::class, FilesApp::class, BooksApp::class, DraftApp::class, TerminalApp::class, SettingsApp::class, ForbiddenApp::class, ...$more]);
        CurrentAppAccess::useCatalog($catalog);
        $this->people = new People();
        $this->store = self::with(new AppAccessStore(), ['orm' => $this->orm, 'users' => $this->people]);
        $this->store->useCatalog($catalog);
        $this->roles = self::with(new RoleStore(), ['orm' => $this->orm, 'appAccess' => $this->store]);
        $this->groups = self::with(new AppGroups(), ['orm' => $this->orm, 'roles' => $this->roles, 'access' => $this->store, 'users' => $this->people]);
        $requestSite = self::with(new RequestSite(), ['tenants' => new Site($site), 'tenancy' => new Sites($sites)]);
        $access = self::with(new CurrentAppAccess(), ['site' => $requestSite, 'access' => self::with(new StoredAppAccess(), ['store' => $this->store])]);
        $this->visit = self::with(new AppsVisit(), ['site' => $requestSite, 'access' => $access, 'policy' => self::with(new OsAuthPolicy(), ['windowMode' => $signIn ? WindowMode::Web : WindowMode::Os, 'authFlag' => ''])]);
        $routes = (new \ReflectionClass(AttributeDiscovery::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(AttributeDiscovery::class, 'routeRegistry'))->setValue($routes, $registry = new RouteRegistry());
        foreach (['/os/app/notes' => ContentPage::class, '/os/app/reading' => MemberPage::class, '/os/app/files' => StaffPage::class] as $path => $class) {
            $registry->register(['type' => 'http-request', 'path' => $path, 'methods' => ['GET'], 'class' => $class]);
        }
        $this->apps = self::with(new SiteApps(), ['visit' => $this->visit, 'store' => $this->store, 'routes' => $routes, 'modules' => new ToolTenantScope(
            static fn (string $class): array => match ($class) {
                BooksApp::class => ['name' => 'books', 'packaged' => false],
                DraftApp::class => ['name' => 'draft', 'packaged' => false],
                default => ['name' => 'os', 'packaged' => true],
            },
            static fn (string $module): array => $module === 'books' ? ['site-b', 'default'] : [],
        )]);
        $this->view = self::with(new AppsView(), ['store' => $this->store, 'groups' => $this->groups, 'roles' => $this->roles, 'access' => $access, 'users' => $this->people, 'apps' => $this->apps, 'visit' => $this->visit]);
        $this->change = self::with(new AppsChange(), ['visit' => $this->visit, 'apps' => $this->apps, 'store' => $this->store, 'groups' => $this->groups, 'users' => $this->people]);
        CurrentRequestStore::set(new Request('POST', '/', [], [], [], ['remote_addr' => '127.0.0.1'], []));
        $this->nobody();
    }

    /** From here on $id asks. */
    public function as(string $id): self
    {
        $user = $this->people->findById($id) ?? throw new \LogicException("no {$id} here");
        AuthContextStore::setUser(new UserPrincipal($user));

        return $this;
    }

    public function nobody(): self
    {
        AuthContextStore::setUser(null);

        return $this;
    }

    public function close(): void
    {
        $this->nobody();
        StoredAppAccess::clear();
        $this->orm->shutdown();
        foreach ($this->statics as [$property, $value]) {
            $property->setValue(null, $value);
        }
    }

    /**
     * @template T of object
     * @param T $service
     * @param array<string, mixed> $parts
     * @return T
     */
    public static function with(object $service, array $parts): object
    {
        foreach ($parts as $name => $part) {
            (new \ReflectionProperty($service, $name))->setValue($service, $part);
        }

        return $service;
    }
}

/** The site of the request, '' for the root one; null for one that was lost. */
final class Site implements TenantContextStoreInterface, TenantContextInterface
{
    public function __construct(private ?string $id) {}
    public function get(): TenantContextInterface { return $this->id === null ? new DefaultTenantContext() : $this; }
    public function tryGet(): ?TenantContextInterface { return $this->id === null ? null : $this; }
    public function set(TenantContextInterface $context): void {}
    public function clear(): void {}
    public function getTenantId(): string { return (string) $this->id; }
    public function isDefault(): bool { return $this->id === ''; }
    public function getLayer(TenantLayerInterface $layer): ?TenantLayerValueInterface { return null; }
    public function hasLayer(TenantLayerInterface $layer): bool { return false; }
}

/** Whether the install has more sites than one. */
final class Sites implements TenancyBootstrapperInterface
{
    public function __construct(private bool $more) {}
    public function isEnabled(): bool { return $this->more; }
    public function resolve(Request $request): ?HttpResponse { return null; }
}

final class People implements PlatformUserRepositoryInterface
{
    /** @var array<string, PlatformUser> */
    private array $rows = [];

    public function __construct()
    {
        foreach ([
            [Install::OWNER, 'owner@install.test', '', UserRole::Owner], [Install::ADMIN_A, 'admin@a.test', 'site-a', UserRole::Admin],
            [Install::EDITOR_A, 'editor@a.test', 'site-a', UserRole::Editor], [Install::MEMBER_A, 'member@a.test', 'site-a', UserRole::Member],
            [Install::EDITOR_B, 'editor@b.test', 'site-b', UserRole::Editor],
        ] as [$id, $email, $site, $role]) {
            $this->save(new PlatformUser(id: $id, email: $email, passwordHash: 'x', tenantId: $site, role: $role));
        }
    }

    /** What the stored accounts cannot be asked about: an id that is none. */
    public ?string $throwOn = null;

    public function findById(string $id): ?PlatformUser
    {
        return $id === $this->throwOn ? throw new \TypeError("no id: {$id}") : $this->rows[$id] ?? null;
    }

    public function findByEmail(string $email, ?string $tenantId = null): ?PlatformUser
    {
        foreach ($this->rows as $user) {
            if ($user->getEmail() === $email && ($tenantId === null || $user->getTenantId() === $tenantId)) {
                return $user;
            }
        }

        return null;
    }

    public function findAll(?string $tenantId = null, bool $includeDisabled = false): array { return array_values($this->rows); }
    public function save(PlatformUser $user): void { $this->rows[$user->getId()] = $user; }
    public function update(PlatformUser $user): void { $this->save($user); }
    public function delete(string $id): void { unset($this->rows[$id]); }
}

#[AsApp(name: 'notes', title: 'Notes', entry: '/os/app/notes')]
final class NotesApp {}

/** For whoever looks after content: an editor's too. */
final class ContentPage implements OsContentSurfaceInterface {}

/** For everybody the console admits. */
final class MemberPage implements OsContentSurfaceInterface, OsMemberSurfaceInterface {}

final class StaffPage implements OsStaffSurfaceInterface {}

#[AsApp(name: 'files', title: 'Files', entry: '/os/app/files')]
final class FilesApp {}

#[AsApp(name: 'books', title: 'Books', entry: '/os/app/books')]
final class BooksApp {}

#[AsApp(name: 'draft', title: 'Draft', entry: '/os/app/draft')]
final class DraftApp {}

#[AsApp(name: 'reading', title: 'Reading', entry: '/os/app/reading', audience: ToolAudience::Members)]
final class ReadingApp {}

#[AsApp(name: 'terminal', title: 'Terminal', entry: '/os/app/terminal', operatorOnly: true)]
final class TerminalApp {}

#[AsApp(name: 'settings', title: 'Settings', entry: '/os/app/settings', essential: true)]
final class SettingsApp {}

/** Its name is a number to an array key. */
#[AsApp(name: '2048', title: 'Tiles', entry: '/os/app/tiles')]
final class TilesApp {}

/** Before `notes` in the catalog, and titled like it. */
#[AsApp(name: 'jotter', title: 'Notes', entry: '/os/app/jotter')]
final class JotterApp {}

#[AsApp(name: 'forbidden', title: 'Forbidden', entry: '/os/app/forbidden', allowed: false)]
final class ForbiddenApp {}
