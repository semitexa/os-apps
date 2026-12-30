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

/** Gives an app of the site to a person or a group: what the Apps window does, by the same rules. */
#[PartOfApp(AppsApp::class)]
#[AsTool(
    name: 'app_grant',
    title: 'Give an app to somebody',
    summary: 'Give an app of this site to a person or to a group.',
    useWhen: 'The user asks to give somebody, or a group, access to an app, or to let them open it.',
    avoidWhen: 'It is about a permission inside an app, a role of an account, or turning an app on for everybody (app_site_state).',
    destructive: false,
    idempotent: true,
    openWorld: false,
    exposeArguments: ['app', 'email', 'group'],
    requiredArguments: ['app'],
    argumentHints: [
        'app' => 'The app: its name or its title, as apps_list says it.',
        'email' => 'The email of the person. Give this or a group, not both.',
        'group' => 'The name of the group. Give this or an email, not both.',
    ],
    surfaces: ['web', 'mcp'],
)]
final class AppGrantTool implements ToolInterface, OsSurfaceSkillInterface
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
        $email = ToolText::argument($arguments, 'email');
        $group = ToolText::argument($arguments, 'group');
        if (($email === '') === ($group === '')) {
            return ToolResult::error('Say one of the two: the email of a person, or the name of a group.');
        }
        $app = ToolText::app(ToolText::argument($arguments, 'app'));

        return ToolText::of($email !== '' ? $this->change->grantToPerson($app, $email) : $this->change->grantToGroupNamed($app, $group));
    }
}
