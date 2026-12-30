<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Payload\Request;

use Semitexa\Authorization\Attribute\AsProtectedPayload;
use Semitexa\Core\Tool\PartOfApp;
use Semitexa\Os\Domain\Contract\OsStaffSurfaceInterface;
use Semitexa\OsApps\Application\Resource\Response\AppsResource;
use Semitexa\OsApps\Application\Service\AppsApp;

/**
 * Every page of the Apps app, at its one address: the OS opens a link in a window of its own only
 * where it leads to an app's entry. `ref` names an app, `person:<id>` or `group:<id>`; `window=groups`
 * is the list of groups. For an owner or an admin of the site; anybody else is refused at the gate.
 */
#[AsProtectedPayload(path: '/os/app/apps', methods: ['GET'], responseWith: AppsResource::class)]
#[PartOfApp(AppsApp::class)]
final class AppsPayload implements OsStaffSurfaceInterface
{
    public const string PERSON = 'person:';
    public const string GROUP = 'group:';

    private string $ref = '';

    private string $window = '';

    private bool $changed = false;

    /** What stands on the page; empty for a list. */
    public function getRef(): string
    {
        return $this->ref;
    }

    public function setRef(string $ref): void
    {
        $this->ref = trim($ref);
    }

    /** The rest of a `ref` of that kind ({@see PERSON}, {@see GROUP}), or null where it is another. */
    public function refOf(string $kind): ?string
    {
        return str_starts_with($this->ref, $kind) ? substr($this->ref, strlen($kind)) : null;
    }

    public function getWindow(): string
    {
        return $this->window;
    }

    public function setWindow(string $window): void
    {
        $this->window = $window;
    }

    /** Whether the page is drawn after a change made on it: it tells the other windows (js/apps.js). */
    public function isChanged(): bool
    {
        return $this->changed;
    }

    public function setChanged(bool $changed): void
    {
        $this->changed = $changed;
    }
}
