<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Application\Service\Tool;

use Semitexa\Core\Attribute\InjectAsReadonly;
use Semitexa\Core\Tool\AsTool;
use Semitexa\Core\Tool\PartOfApp;
use Semitexa\Core\Tool\ToolCall;
use Semitexa\Core\Tool\ToolInterface;
use Semitexa\Core\Tool\ToolResult;
use Semitexa\Os\Domain\Contract\OsSurfaceSkillInterface;
use Semitexa\OsApps\Application\Payload\Request\AppsPayload;
use Semitexa\OsApps\Application\Service\AppsApp;
use Semitexa\OsApps\Application\Service\AppsChange;

/** Sets what the site says about an app: for the owner of the install. */
#[PartOfApp(AppsApp::class)]
#[AsTool(
    name: 'app_site_state',
    title: 'Turn an app on or off on this site',
    summary: 'Set what this site says about an app: on, off, restricted to those it is given to, or not set.',
    useWhen: 'The owner of the installation asks to turn an app on or off on this site, or to restrict it to chosen people.',
    avoidWhen: 'One person or group is to get or lose the app (app_grant, app_revoke).',
    destructive: true,
    idempotent: true,
    openWorld: false,
    exposeArguments: ['app', 'state'],
    requiredArguments: ['app', 'state'],
    argumentHints: [
        'app' => 'The app: its name or its title, as apps_list says it.',
        'state' => 'One of: on, off, restricted, unset. unset: the app itself decides again.',
    ],
    surfaces: ['web', 'mcp'],
    operatorOnly: true,
)]
final class AppSiteStateTool implements ToolInterface, OsSurfaceSkillInterface
{
    #[InjectAsReadonly]
    protected AppsChange $change;

    /** Whom the console does not open the window to, it does not offer the tool either. */
    public static function surface(): string
    {
        return AppsPayload::class;
    }

    public function call(array $arguments, ToolCall $call): ToolResult
    {
        $state = strtolower(ToolText::argument($arguments, 'state'));
        if (!in_array($state, ['on', 'off', 'restricted', 'unset'], true)) {
            return ToolResult::error('The state is one of: on, off, restricted, unset.');
        }

        return ToolText::of($this->change->setState(ToolText::app(ToolText::argument($arguments, 'app')), $state === 'unset' ? '' : $state));
    }
}
