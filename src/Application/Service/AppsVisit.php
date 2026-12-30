<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Service;

use Semitexa\Auth\Context\AuthContextStore;
use Semitexa\Core\Attribute\AsService;
use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\Core\Auth\AuthenticatableInterface;
use Semitexa\Core\Lifecycle\CurrentRequestStore;
use Semitexa\Core\Tool\AppAccessSubject;
use Semitexa\Os\Application\Service\OsAuthPolicy;
use Semitexa\Os\Auth\OsDesktopPrincipal;
use Semitexa\Platform\User\Application\Service\AppAccessSubjects;
use Semitexa\Platform\User\Application\Service\CurrentAppAccess;
use Semitexa\Platform\User\Application\Service\RequestSite;

/**
 * Who asks, and on which site: what every window, form and tool of this package starts from.
 * Read from the request each time, nothing is kept.
 */
#[AsService]
final class AppsVisit
{
    /** The name of this app in the catalog ({@see AppsApp}). */
    public const string APP = 'Apps';

    #[InjectAsReadonly]
    protected RequestSite $site;

    #[InjectAsReadonly]
    protected CurrentAppAccess $access;

    #[InjectAsReadonly]
    protected OsAuthPolicy $policy;

    /** The site of the request: '' for the only or the root site, null for one that was lost. */
    public function siteId(): ?string
    {
        return $this->site->id();
    }

    /** Whether the install has more sites than one. */
    public function hasSites(): bool
    {
        return $this->site->hasTenancy();
    }

    /**
     * Who may change access on this site: its admin or the owner of the install. Null for anybody
     * else, and where the site was lost. With sign-in off it is the person at the machine, as the
     * console has it; in a job or a command, where nobody asks, it is nobody.
     */
    public function keeper(): ?AppAccessSubject
    {
        $siteId = $this->siteId();
        if ($siteId === null) {
            return null;
        }
        $subject = AppAccessSubjects::of($this->person(), $siteId, $this->site->context());

        return $subject->owner || $subject->administers($siteId) ? $subject : null;
    }

    /**
     * The same for a change: it comes by a form's route or a tool's, which are part of no app or may
     * be, so what the site says about Apps itself is asked here, whichever door it was.
     */
    public function keeperOfOpenApp(): ?AppAccessSubject
    {
        $keeper = $this->keeper();

        return $keeper !== null && $this->access->decide(self::APP, $this->person())->opens(true) ? $keeper : null;
    }

    private function person(): ?AuthenticatableInterface
    {
        return AuthContextStore::getUser()
            ?? (CurrentRequestStore::get() !== null && !$this->policy->isRequired() ? new OsDesktopPrincipal() : null);
    }
}
