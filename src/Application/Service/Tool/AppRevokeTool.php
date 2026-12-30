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
use Semitexa\Platform\User\Application\Service\AppAccessStore;

/** Takes an app of the site back from a person or a group. */
#[PartOfApp(AppsApp::class)]
#[AsTool(
    name: 'app_revoke',
    title: 'Take an app back',
    summary: 'Take an app of this site back from a person or a group it was given to.',
    useWhen: 'The user asks to take away somebody\'s, or a group\'s, access to an app.',
    avoidWhen: 'The app is to be closed to everybody (app_site_state), or the account is to be switched off (Users).',
    destructive: true,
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
final class AppRevokeTool implements ToolInterface, OsSurfaceSkillInterface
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

        return ToolText::of($email !== '' ? $this->change->takeBackFrom($app, AppAccessStore::USER, $email) : $this->change->takeBackFrom($app, AppAccessStore::ROLE, $group));
    }
}
