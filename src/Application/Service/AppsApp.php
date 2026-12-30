<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Service;

use Semitexa\Core\Tool\AppWindow;
use Semitexa\Core\Tool\AsApp;

/**
 * The Apps app: which apps a site has and who opens each. Identity, entry and
 * windows only: every rule is semitexa/platform-user's (AppAccessStore, AppGroups).
 */
#[AsApp(
    name: AppsVisit::APP,
    title: 'Apps',
    entry: '/os/app/apps',
    icon: 'layout-grid',
    summary: 'Open Apps to see the apps of this site, turn one on or off, and choose the people and groups who open it.',
    useWhen: 'The user asks which apps there are, who has access to an app, to give or take away an app, to switch one off, or about groups of people.',
)]
#[AppWindow(askUnsaved: false, buttons: ['save'])]
#[AppWindow('groups', askUnsaved: false, buttons: ['save'])]
final class AppsApp
{
}
