<?php

declare(strict_types=1);

namespace Semitexa\OsApps;

use Semitexa\Core\Attribute\Capability;

/** What this package offers, for the capability catalog. Nothing reads this at runtime. */
#[Capability(
    id: 'os.apps',
    summary: 'An app of Semitexa OS that says who opens which app: on, off or restricted on a site, granted to people and to groups, and the groups themselves.',
    useWhen: 'A site needs to give an app of the console to some of its people only, to switch one off, or to keep groups that apps are granted to, without the command line.',
    avoidWhen: 'It is about what somebody may do inside an app, or about a route of your own: that is a permission or a policy, not access to an app.',
    replaces: [
        'a hand-made settings page with a list of who may open what',
        'an array of allowed emails in a handler',
    ],
)]
final class Capabilities
{
}
